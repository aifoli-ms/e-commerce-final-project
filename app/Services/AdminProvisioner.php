<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - AI helped implement create() and added structured
 *   error handling and explanatory comments.
 *
 * My contribution:
 * - I contributed the remaining 60%, integrating the helper with the
 *   rest of the Delish by Harness architecture and configuration.
 */
declare(strict_types=1);

namespace App\Services;

use App\Controllers\AdminController;

use App\Controllers\AccountController;

use PDO;
use App\Models\AdminRepository;

// Create the first administrator through a controlled setup process.
final class AdminProvisioner
{
    // Keep the database connection used to provision the administrator.
    public function __construct(private PDO $db) {}
    // Check the details and create the first admin while preventing simultaneous provisioning.
    public function create(string $first, string $last, string $email, string $password): int
    {
        $first = AdminController::text($first, 100, 'first name');
        $last = AdminController::text($last, 100, 'last name');
        $email = AccountController::email($email);
        if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new \InvalidArgumentException('Password must contain 12–72 bytes.');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $records = new AdminRepository($this->db);
        if (!$records->provisionLock()) {
            throw new \RuntimeException('Admin provisioning is busy. Retry later.');
        }
        try {
            $this->db->beginTransaction();
            if ($records->hasAdmin()) {
                throw new \InvalidArgumentException('An administrator already exists. Provisioning made no changes.');
            }
            $id = $records->createAdmin($first, $last, $email, $hash);
            $records->audit($id, 'provision', 'administrator', $id, ['method' => 'controlled-cli']);
            $this->db->commit();
            return $id;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($error instanceof \PDOException && ($error->errorInfo[1] ?? 0) === 1062) {
                throw new \InvalidArgumentException(
                    'That email is already registered. No existing account was promoted.',
                );
            }
            throw $error;
        } finally {
            $records->releaseProvisionLock();
        }
    }
}
