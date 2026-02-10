<?php
namespace App\Controller;

use App\Security\Auth;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class ImportController
{
    public function __construct(
        private readonly Connection $conn,
        private readonly Auth $auth
    ) {}

    #[Route('/imports/contacts', methods: ['POST'])]
    public function importContacts(Request $request): JsonResponse
    {
        $user = $this->auth->requireUser($request);

        $file = $request->files->get('file');
        if (!$file) return new JsonResponse(['detail' => 'file requis (multipart)'], 400);

        $content = file_get_contents($file->getPathname()) ?: '';
        $lines = preg_split("/\r\n|\n|\r/", $content);

        if (!$lines || count($lines) < 2) {
            return new JsonResponse(['imported' => 0, 'skipped' => 0, 'errors' => [['line' => 1, 'error' => 'CSV vide']]], 200);
        }

        $header = str_getcsv(array_shift($lines));
        $imported = 0;
        $skipped = 0;
        $errors = [];

        $map = array_flip($header);

        $this->conn->beginTransaction();
        try {
            $lineNo = 1;
            foreach ($lines as $line) {
                $lineNo++;
                if (trim($line) === '') continue;
                $cols = str_getcsv($line);

                $firstname = trim((string)($cols[$map['firstname']] ?? ''));
                $lastname = trim((string)($cols[$map['lastname']] ?? ''));
                $email = strtolower(trim((string)($cols[$map['email']] ?? '')));
                $entityId = (int)($cols[$map['entity_id']] ?? $user['entity_id']);

                if ($email === '') {
                    $errors[] = ['line' => $lineNo, 'error' => 'email obligatoire'];
                    continue;
                }

                $exists = $this->conn->fetchOne(
                    'SELECT 1 FROM contact WHERE email = :e AND entity_id = :eid',
                    ['e' => $email, 'eid' => $entityId]
                );
                if ($exists) {
                    $skipped++;
                    continue;
                }

                $this->conn->insert('contact', [
                    'firstname' => $firstname,
                    'lastname' => $lastname,
                    'email' => $email,
                    'entity_id' => $entityId,
                ]);
                $imported++;
            }
            $this->conn->commit();
        } catch (\Throwable $e) {
            $this->conn->rollBack();
            return new JsonResponse(['detail' => 'Import failed', 'error' => $e->getMessage()], 500);
        }

        return new JsonResponse(['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors]);
    }
}
