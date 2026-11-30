<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Writes audit events independently of the action being audited.
 */
final class AuditRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function record(?int $userId, string $action, string $entity, ?int $entityId, array $details = []): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO audit_logs (user_id, action, entity, entity_id, details)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId,
            $action,
            $entity,
            $entityId,
            json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    public function latest(int $limit = 500): array
    {
        $stmt = $this->pdo->prepare("
            SELECT al.*, u.email AS user_email
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            ORDER BY al.id DESC
            LIMIT ?
        ");
        $stmt->bindValue(1, max(1, min($limit, 500)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
