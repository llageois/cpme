<?php
namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:seed', description: 'Create tables (if needed) and seed demo data')]
class SeedCommand extends Command
{
    public function __construct(private readonly Connection $conn)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->createTables();

        $count = (int)$this->conn->fetchOne('SELECT COUNT(1) FROM entity');
        if ($count > 0) {
            $output->writeln('<info>Seed already done.</info>');
            return Command::SUCCESS;
        }

        // Entities: NATIONAL (1) -> UR 11 -> UT 1101
        $this->conn->insert('entity', ['type' => 'NATIONAL', 'name' => 'CPME National', 'parent_id' => null]);
        $nationalId = (int)$this->conn->lastInsertId();

        $this->conn->insert('entity', ['type' => 'UR', 'name' => 'UR 11', 'parent_id' => $nationalId]);
        $urId = (int)$this->conn->lastInsertId();

        $this->conn->insert('entity', ['type' => 'UT', 'name' => 'UT 1101', 'parent_id' => $urId]);
        $utId = (int)$this->conn->lastInsertId();

        // Users
        $this->insertUser('admin@cpme.test', 'admin123', 'NATIONAL_ADMIN', $nationalId);
        $this->insertUser('ur@cpme.test', 'ur123', 'UR_MANAGER', $urId);
        $this->insertUser('ut@cpme.test', 'ut123', 'UT_MANAGER', $utId);
        $this->insertUser('user@cpme.test', 'user123', 'UT_USER', $utId);

        // Sample tickets
        $now = (new \DateTimeImmutable())->format('c');
        $adminId = (int)$this->conn->fetchOne('SELECT id FROM app_user WHERE email = :e', ['e' => 'admin@cpme.test']);
        $utManagerId = (int)$this->conn->fetchOne('SELECT id FROM app_user WHERE email = :e', ['e' => 'ut@cpme.test']);

        $this->conn->insert('ticket', [
            'title' => 'Demande accès outil',
            'description' => 'Besoin d\'un accès pour un nouvel arrivant.',
            'status' => 'OPEN',
            'entity_id' => $utId,
            'created_by' => $utManagerId,
            'visibility' => 'UT',
            'is_sensitive' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->conn->insert('ticket', [
            'title' => 'Incident - formulaire HS',
            'description' => 'Erreur 500 sur formulaire adhésion.',
            'status' => 'IN_PROGRESS',
            'entity_id' => $urId,
            'created_by' => $adminId,
            'visibility' => 'SELF',
            'is_sensitive' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $output->writeln('<info>Seed done.</info>');
        return Command::SUCCESS;
    }

    private function createTables(): void
    {
        $this->conn->executeStatement("
            CREATE TABLE IF NOT EXISTS entity (
              id SERIAL PRIMARY KEY,
              type VARCHAR(20) NOT NULL,
              name VARCHAR(120) NOT NULL,
              parent_id INT NULL REFERENCES entity(id) ON DELETE SET NULL
            );
        ");

        $this->conn->executeStatement("
            CREATE TABLE IF NOT EXISTS app_user (
              id SERIAL PRIMARY KEY,
              email VARCHAR(190) UNIQUE NOT NULL,
              password_hash VARCHAR(255) NOT NULL,
              role VARCHAR(30) NOT NULL,
              entity_id INT NOT NULL REFERENCES entity(id)
            );
        ");

        $this->conn->executeStatement("
            CREATE TABLE IF NOT EXISTS ticket (
              id SERIAL PRIMARY KEY,
              title VARCHAR(160) NOT NULL,
              description TEXT NOT NULL,
              status VARCHAR(20) NOT NULL,
              entity_id INT NOT NULL REFERENCES entity(id),
              created_by INT NOT NULL REFERENCES app_user(id),
              visibility VARCHAR(10) NOT NULL,
              is_sensitive BOOLEAN NOT NULL DEFAULT FALSE,
              created_at TEXT NOT NULL,
              updated_at TEXT NOT NULL
            );
        ");

        $this->conn->executeStatement("
            CREATE TABLE IF NOT EXISTS audit_log (
              id SERIAL PRIMARY KEY,
              ts TEXT NOT NULL,
              user_id INT NOT NULL,
              role VARCHAR(30) NOT NULL,
              actor_entity_id INT NOT NULL,
              action VARCHAR(10) NOT NULL,
              resource_type VARCHAR(40) NOT NULL,
              resource_id INT NOT NULL,
              details JSONB NOT NULL DEFAULT '{}'::jsonb
            );
        ");

        $this->conn->executeStatement("
            CREATE TABLE IF NOT EXISTS contact (
              id SERIAL PRIMARY KEY,
              firstname VARCHAR(80) NOT NULL DEFAULT '',
              lastname VARCHAR(80) NOT NULL DEFAULT '',
              email VARCHAR(190) NOT NULL,
              entity_id INT NOT NULL REFERENCES entity(id)
            );
        ");

        $this->conn->executeStatement("CREATE INDEX IF NOT EXISTS idx_contact_email_entity ON contact(email, entity_id);");
    }

    private function insertUser(string $email, string $password, string $role, int $entityId): void
    {
        $this->conn->insert('app_user', [
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_BCRYPT),
            'role' => $role,
            'entity_id' => $entityId,
        ]);
    }
}
