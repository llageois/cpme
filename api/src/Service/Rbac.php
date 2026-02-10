<?php
namespace App\Service;

use Doctrine\DBAL\Connection;

class Rbac
{
    public function __construct(private readonly Connection $conn) {}

    public function descendantEntityIds(int $entityId): array
    {
        $ids = [$entityId];
        $queue = [$entityId];

        while ($queue) {
            $current = array_shift($queue);
            $children = $this->conn->fetchFirstColumn(
                'SELECT id FROM entity WHERE parent_id = :p',
                ['p' => $current]
            );
            foreach ($children as $cid) {
                $cid = (int)$cid;
                if (!in_array($cid, $ids, true)) {
                    $ids[] = $cid;
                    $queue[] = $cid;
                }
            }
        }
        return $ids;
    }

    public function allowedEntityIds(array $user): array
    {
        // TODO candidat : NATIONAL_ADMIN => tout
        // TODO candidat : UR_MANAGER => son UR + UT enfants
        // TODO candidat : UT_MANAGER => son UT
        // TODO candidat : UT_USER => son UT (mais lecture filtrée par canReadTicket)
        if (($user['role'] ?? '') === 'NATIONAL_ADMIN') {
            return array_map('intval', $this->conn->fetchFirstColumn('SELECT id FROM entity'));
        }
        return [(int)$user['entity_id']];
    }

    public function canReadTicket(array $user, array $ticket): bool
    {
        // TODO candidat : implémenter les règles du README
        return ($user['role'] ?? '') === 'NATIONAL_ADMIN';
    }

    public function canWriteTicket(array $user, array $ticket): bool
    {
        // TODO candidat : implémenter les règles d’écriture
        return ($user['role'] ?? '') === 'NATIONAL_ADMIN';
    }
}
