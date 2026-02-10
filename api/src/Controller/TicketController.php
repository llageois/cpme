<?php
namespace App\Controller;

use App\Security\Auth;
use App\Service\Audit;
use App\Service\Rbac;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class TicketController
{
    public function __construct(
        private readonly Connection $conn,
        private readonly Auth $auth,
        private readonly Rbac $rbac,
        private readonly Audit $audit,
    ) {}

    #[Route('/tickets', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $user = $this->auth->requireUser($request);
        $status = $request->query->get('status');
        $allowedIds = $this->rbac->allowedEntityIds($user);

        // TODO candidat : améliorer filtrage + appliquer canReadTicket systématiquement
        $sql = 'SELECT * FROM ticket WHERE entity_id = ANY(:ids)';
        $params = ['ids' => '{'.implode(',', array_map('intval', $allowedIds)).'}'];
        $types = ['ids' => \Doctrine\DBAL\ParameterType::STRING];

        if ($status) {
            $sql .= ' AND status = :st';
            $params['st'] = $status;
        }
        $sql .= ' ORDER BY created_at DESC';

        $rows = $this->conn->fetchAllAssociative($sql, $params, $types);

        $out = [];
        foreach ($rows as $t) {
            if ($this->rbac->canReadTicket($user, $t)) {
                $out[] = $this->normalizeTicket($t);
            }
        }
        return new JsonResponse($out);
    }

    #[Route('/tickets', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->auth->requireUser($request);
        $data = json_decode($request->getContent() ?: "{}", true);

        $title = trim((string)($data['title'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));

        if ($title === '' || $description === '') {
            return new JsonResponse(['detail' => 'title et description requis'], 400);
        }

        $now = (new \DateTimeImmutable())->format('c');

        $this->conn->insert('ticket', [
            'title' => $title,
            'description' => $description,
            'status' => (string)($data['status'] ?? 'OPEN'),
            'entity_id' => (int)$user['entity_id'],
            'created_by' => (int)$user['id'],
            'visibility' => (string)($data['visibility'] ?? 'SELF'),
            'is_sensitive' => (bool)($data['is_sensitive'] ?? false),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $id = (int)$this->conn->lastInsertId();
        $this->audit->write($user, 'CREATE', 'Ticket', $id, ['title' => $title]);

        $ticket = $this->conn->fetchAssociative('SELECT * FROM ticket WHERE id = :id', ['id' => $id]);
        return new JsonResponse($this->normalizeTicket($ticket), 201);
    }

    #[Route('/tickets/{id}', methods: ['GET'])]
    public function getOne(Request $request, int $id): JsonResponse
    {
        $user = $this->auth->requireUser($request);
        $ticket = $this->conn->fetchAssociative('SELECT * FROM ticket WHERE id = :id', ['id' => $id]);

        if (!$ticket) return new JsonResponse(['detail' => 'Not found'], 404);
        if (!$this->rbac->canReadTicket($user, $ticket)) return new JsonResponse(['detail' => 'Forbidden'], 403);

        return new JsonResponse($this->normalizeTicket($ticket));
    }

    #[Route('/tickets/{id}', methods: ['PATCH'])]
    public function patch(Request $request, int $id): JsonResponse
    {
        $user = $this->auth->requireUser($request);
        $ticket = $this->conn->fetchAssociative('SELECT * FROM ticket WHERE id = :id', ['id' => $id]);

        if (!$ticket) return new JsonResponse(['detail' => 'Not found'], 404);
        if (!$this->rbac->canWriteTicket($user, $ticket)) return new JsonResponse(['detail' => 'Forbidden'], 403);

        $before = $ticket;
        $data = json_decode($request->getContent() ?: "{}", true);

        $update = [];
        foreach (['title','description','status','visibility'] as $k) {
            if (array_key_exists($k, $data)) $update[$k] = (string)$data[$k];
        }
        if (array_key_exists('is_sensitive', $data)) $update['is_sensitive'] = (bool)$data['is_sensitive'];

        $update['updated_at'] = (new \DateTimeImmutable())->format('c');

        if ($update) $this->conn->update('ticket', $update, ['id' => $id]);

        $after = $this->conn->fetchAssociative('SELECT * FROM ticket WHERE id = :id', ['id' => $id]);
        $diff = [];
        foreach ($after as $k => $v) {
            if (($before[$k] ?? null) != $v) {
                $diff[$k] = ['from' => $before[$k] ?? null, 'to' => $v];
            }
        }

        $this->audit->write($user, 'UPDATE', 'Ticket', $id, ['diff' => $diff]);

        return new JsonResponse($this->normalizeTicket($after));
    }

    #[Route('/tickets/search', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $user = $this->auth->requireUser($request);
        $q = (string)$request->query->get('q', '');

        // ❌ Vulnérable volontairement : injection SQL possible via q
        // TODO candidat : corriger via requête paramétrée et appliquer RBAC
        $sql = "
            SELECT * FROM ticket
            WHERE title ILIKE '%$q%'
            ORDER BY created_at DESC
            LIMIT 50
        ";

        $rows = $this->conn->fetchAllAssociative($sql);
        return new JsonResponse(array_map([$this, 'normalizeTicket'], $rows));
    }

    private function normalizeTicket(?array $t): array
    {
        if (!$t) return [];
        return [
            'id' => (int)$t['id'],
            'title' => (string)$t['title'],
            'description' => (string)$t['description'],
            'status' => (string)$t['status'],
            'entity_id' => (int)$t['entity_id'],
            'created_by' => (int)$t['created_by'],
            'visibility' => (string)$t['visibility'],
            'is_sensitive' => (bool)$t['is_sensitive'],
            'created_at' => (string)$t['created_at'],
            'updated_at' => (string)$t['updated_at'],
        ];
    }
}
