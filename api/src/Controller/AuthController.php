<?php
namespace App\Controller;

use App\Security\Auth;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class AuthController
{
    public function __construct(
        private readonly Connection $conn,
        private readonly Auth $auth
    ) {}

    #[Route('/auth/login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent() ?: "{}", true);
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');

        $user = $this->conn->fetchAssociative(
            'SELECT id, email, password_hash, role, entity_id FROM app_user WHERE email = :e',
            ['e' => $email]
        );

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return new JsonResponse(['detail' => 'Bad credentials'], 401);
        }

        $token = $this->auth->issueToken($user);
        return new JsonResponse(['access_token' => $token, 'token_type' => 'bearer']);
    }

    #[Route('/auth/me', methods: ['GET'])]
    public function me(Request $request): JsonResponse
    {
        $user = $this->auth->requireUser($request);
        return new JsonResponse([
            'id' => (int)$user['id'],
            'email' => (string)$user['email'],
            'role' => (string)$user['role'],
            'entity_id' => (int)$user['entity_id'],
        ]);
    }
}
