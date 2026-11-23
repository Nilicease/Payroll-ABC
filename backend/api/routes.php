<?php

Route('POST', '/login', function () {

    global $pdo;

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    // 1. Read JSON request body
    $data = json_decode(file_get_contents('php://input'), true);

    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    // 2. Validate input
    if ($email === '' || $password === '') {
        http_response_code(400);

        return json_encode([
            'success' => false,
            'message' => 'Email and password are required.'
        ]);
    }

    // 3. Find user
    $sql = "SELECT id, email, password, role, status FROM users WHERE email = ?";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$email]);

    $user = $stmt->fetch();

    // 4. Verify password
    if (
        !$user
        || $user['status'] !== 'active'
        || !password_verify($password, $user['password'])
    ) {

        http_response_code(401);

        return json_encode([
            'success' => false,
            'message' => 'Invalid email or password.'
        ]);
    }

    // 5. Regenerate session ID
    session_regenerate_id(true);

    // 6. Save authenticated user information
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['email'];
    $_SESSION['role'] = $user['role'];

    // 7. Return response
    return json_encode([
        'success' => true,
        'message' => 'Login successful.',
        'user' => [
            'id' => $user['id'],
            'username' => $user['email'],
            'email' => $user['email'],
            'role' => $user['role']
        ]
    ]);
});

Route('POST', '/success', function () {
    return json_encode([
        'success' => true,
        'message' => 'Hello'
    ]);
});