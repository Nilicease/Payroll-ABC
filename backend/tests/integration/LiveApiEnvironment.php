<?php

declare(strict_types=1);

/**
 * Boots the real PHP built-in web server with an isolated migrated SQLite DB.
 */
final class LiveApiEnvironment
{
    private string $temporaryDirectory;
    private string $databasePath;
    private string $baseUrl;
    private mixed $server = null;

    public function __construct(private string $backendPath)
    {
        $this->temporaryDirectory = sys_get_temp_dir() . '/payroll-live-test-' . bin2hex(random_bytes(6));
        if (!mkdir($this->temporaryDirectory, 0700)) {
            throw new RuntimeException('Could not create temporary live-test directory.');
        }

        $this->databasePath = $this->temporaryDirectory . '/test.sqlite';
        $this->runMigration();
        $this->startWebServer();
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    public function database(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->databasePath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        return $pdo;
    }

    public function request(
        string $method,
        string $path,
        ?array $payload = null,
        ?string $sessionId = null
    ): array {
        $curl = curl_init($this->baseUrl . $path);
        $headers = ['Accept: application/json'];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($sessionId !== null) {
            $headers[] = 'Cookie: PHPSESSID=' . $sessionId;
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADER => true,
            CURLOPT_POSTFIELDS => $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 5,
        ]);

        $response = curl_exec($curl);
        if ($response === false) {
            throw new RuntimeException('Live API request failed: ' . curl_error($curl));
        }

        $headerSize = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $httpStatus = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $headerText = substr($response, 0, $headerSize);
        $body = substr($response, $headerSize);
        preg_match('/^Set-Cookie:\s*PHPSESSID=([^;\r\n]+)/mi', $headerText, $cookie);
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Invalid JSON for {$method} {$path}: {$body}");
        }

        return [
            'http' => $httpStatus,
            'body' => $decoded,
            'cookie' => $cookie[1] ?? $sessionId,
        ];
    }

    public function __destruct()
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        foreach (glob($this->temporaryDirectory . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->temporaryDirectory)) {
            rmdir($this->temporaryDirectory);
        }
    }

    private function runMigration(): void
    {
        $migration = $this->backendPath . '/database/migration.php';
        $environment = array_merge(getenv(), ['PAYROLL_DB_PATH' => $this->databasePath]);
        $process = proc_open(
            [PHP_BINARY, $migration],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname($this->backendPath),
            $environment
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Could not run test database migrations.');
        }

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0) {
            throw new RuntimeException("Test migration failed:\n{$stdout}\n{$stderr}");
        }
    }

    private function startWebServer(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $error, $message);
        if ($socket === false) {
            throw new RuntimeException("Could not reserve test port: {$message} ({$error})");
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $port = (int) substr(strrchr($address, ':'), 1);
        $this->baseUrl = "http://127.0.0.1:{$port}";

        $environment = array_merge(getenv(), ['PAYROLL_DB_PATH' => $this->databasePath]);
        $logPath = $this->temporaryDirectory . '/server.log';
        $this->server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $this->backendPath, $this->backendPath . '/index.php'],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', $logPath, 'a'],
                2 => ['file', $logPath, 'a'],
            ],
            $pipes,
            $this->backendPath,
            $environment
        );
        if (!is_resource($this->server)) {
            throw new RuntimeException('Could not start PHP built-in web server.');
        }

        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 1]]);
        for ($attempt = 0; $attempt < 50; $attempt++) {
            if (@file_get_contents($this->baseUrl . '/whoami', false, $context) !== false) {
                echo "PHP built-in server listening at {$this->baseUrl}\n";
                return;
            }
            usleep(100000);
        }

        $log = file_get_contents($logPath);
        throw new RuntimeException("PHP built-in web server did not start:\n{$log}");
    }
}
