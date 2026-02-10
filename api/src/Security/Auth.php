<?php
namespace App\Security;

use Doctrine\DBAL\Connection;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

class Auth
{
    public function __construct(
        private readonly Connection $conn,
        private readonly string $jwtSecret
    ) {}

    public function issueToken(array $userRow): string
    {
        $payload = [
            'sub' => $userRow['email'],
            'uid' => (int)$userRow['id'],
            'iat' => time(),
            'exp' => time() + 60 * 60 * 8,
        ];
        return JWT::encode($payload, $this->jwtSecret, 'HS256');
    }

    public function requireUser(Request $request): array
    {
        $auth = (string)$request->headers->get('Authorization', '');
        if (!str_starts_with($auth, 'Bearer ')) {
            throw new UnauthorizedHttpException('Bearer', 'Missing token');
        }
        $token = substr($auth, 7);

        try {
            $decoded = JWT::decode($token, new Key($this->jwtSecret, 'HS256'));
        } catch (\Throwable) {
            throw new UnauthorizedHttpException('Bearer', 'Invalid token');
        }

        $email = $decoded->sub ?? null;
        if (!$email) {
            throw new UnauthorizedHttpException('Bearer', 'Invalid token');
        }

        $user = $this->conn->fetchAssociative(
            'SELECT id, email, password_hash, role, entity_id FROM app_user WHERE email = :e',
            ['e' => $email]
        );
        if (!$user) {
            throw new UnauthorizedHttpException('Bearer', 'Unknown user');
        }
        return $user;
    }
}
