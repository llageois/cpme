<?php
namespace App\Service;

use Doctrine\DBAL\Connection;

class Audit
{
    public function __construct(private readonly Connection $conn) {}

    public function write(array $user, string $action, string $resourceType, int $resourceId, array $details = []): void
    {
        $this->conn->insert('audit_log', [
            'ts' => (new \DateTimeImmutable())->format('c'),
            'user_id' => (int)$user['id'],
            'role' => (string)$user['role'],
            'actor_entity_id' => (int)$user['entity_id'],
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
