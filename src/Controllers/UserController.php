<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Request;
use GaragePro\Core\Response;
use GaragePro\Core\Auth;
use GaragePro\Core\Database;
use GaragePro\Services\RefreshTokenService;
use GaragePro\Validators\UserValidator;

/**
 * User Controller — Gebruikersbeheer (alleen admin)
 *
 * Wachtwoorden worden NOOIT in code opgeslagen.
 * Alles gaat via MariaDB met bcrypt hashing.
 */
class UserController extends Controller
{
    private Auth $auth;

    public function __construct(?Request $request = null)
    {
        parent::__construct($request);
        $this->auth = new Auth();
    }

    /**
     * Pure guard-beslissing (testbaar): null = toegestaan, anders
     * de reden waarom demotie/deactivatie/verwijdering geblokkeerd is.
     * Voorkomt dat de laatste actieve admin (of jezelf) het systeem
     * zonder beheerder achterlaat.
     */
    public static function guardReason(
        bool $isSelf,
        string $targetRole,
        bool $targetActive,
        int $otherActiveAdmins,
        ?string $newRole,
        ?bool $newActive,
        bool $deleting
    ): ?string {
        if ($deleting && $isSelf) {
            return 'Je kunt je eigen account niet verwijderen';
        }
        $losesAdmin = $targetRole === 'admin' && $targetActive && (
            $deleting
            || ($newRole !== null && $newRole !== 'admin')
            || $newActive === false
        );
        if ($losesAdmin && $isSelf) {
            return 'Je kunt je eigen admin-rechten niet intrekken of jezelf deactiveren';
        }
        if ($losesAdmin && $otherActiveAdmins < 1) {
            return 'De laatste actieve beheerder kan niet gedegradeerd, '
                . 'gedeactiveerd of verwijderd worden';
        }
        return null;
    }

    private function otherActiveAdmins(int $excludeId): int
    {
        $row = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM users
             WHERE role = 'admin' AND is_active = 1 AND id != ?",
            [$excludeId]
        );
        return (int) ($row['c'] ?? 0);
    }

    /**
     * Lijst alle gebruikers (zonder wachtwoord hash)
     */
    public function index(): Response
    {
        try {
            $this->requireRole('admin');

            $users = Database::fetchAll(
                'SELECT id, email, name, role, is_active, last_login, created_at, updated_at
                 FROM users ORDER BY created_at DESC'
            );

            // Cast types
            foreach ($users as &$u) {
                $u['id'] = (int)$u['id'];
                $u['is_active'] = (bool)$u['is_active'];
            }

            return $this->success($users);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->unauthorized($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            return $this->forbidden($e->getMessage());
        } catch (\Exception $e) {
            $this->getLogger()->error('Gebruikers ophalen mislukt', ['error' => $e->getMessage()]);
            return $this->error('Kan gebruikers niet ophalen', 'SERVER_ERROR', [], 500);
        }
    }

    /**
     * Haal één gebruiker op
     */
    public function show(): Response
    {
        try {
            $this->requireRole('admin');
            $id = (int)$this->getRequest()->getParam('id');

            $db = Database::getInstance();
            $stmt = $db->prepare(
                'SELECT id, email, name, role, is_active, last_login, created_at, updated_at 
                 FROM users WHERE id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$user) {
                return $this->notFound('Gebruiker niet gevonden');
            }

            $user['id'] = (int)$user['id'];
            $user['is_active'] = (bool)$user['is_active'];

            return $this->success($user);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->unauthorized($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            return $this->forbidden($e->getMessage());
        } catch (\Exception $e) {
            return $this->error('Kan gebruiker niet ophalen', 'SERVER_ERROR', [], 500);
        }
    }

    /**
     * Maak een nieuwe gebruiker aan (alleen admin)
     */
    public function store(): Response
    {
        try {
            $this->requireRole('admin');

            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->unknownFieldsError(
                    $data,
                    ['name', 'email', 'password', 'role', 'is_active']
                )
            ) {
                return $unknownError;
            }
            // Validatie via UserValidator
            $validator = new UserValidator(true);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

            $email = trim($data['email'] ?? '');
            $password = $data['password'] ?? '';
            $name = trim($data['name'] ?? 'monteur');
            $role = $data['role'] ?? 'monteur';

            $db = Database::getInstance();

            // Check of email al bestaat
            $checkStmt = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $checkStmt->execute([':email' => $email]);
            if ($checkStmt->fetch()) {
                return $this->error('Dit email adres is al geregistreerd', 'DUPLICATE_EMAIL', [], 409);
            }

            // Hash wachtwoord met bcrypt en sla op in database
            $passwordHash = $this->auth->hashPassword($password);

            $isActive = !isset($data['is_active']) || $data['is_active'] ? 1 : 0;
            $insertStmt = $db->prepare(
                'INSERT INTO users (email, password_hash, name, role, is_active, must_change_password, created_at)
                 VALUES (:email, :password_hash, :name, :role, :is_active, 1, NOW())'
            );
            $insertStmt->execute([
                ':email' => $email,
                ':password_hash' => $passwordHash,
                ':name' => $name,
                ':role' => $role,
                ':is_active' => $isActive,
            ]);

            $userId = (int)$db->lastInsertId();

            $this->getLogger()->info('Nieuwe gebruiker aangemaakt door admin', [
                'user_id' => $userId,
                'email' => $email,
                'role' => $role,
            ]);

            return $this->success([
                'id' => $userId,
                'email' => $email,
                'name' => $name,
                'role' => $role,
                'is_active' => (bool) $isActive,
            ], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->unauthorized($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            return $this->forbidden($e->getMessage());
        } catch (\Exception $e) {
            $this->getLogger()->error('Gebruiker aanmaken mislukt', ['error' => $e->getMessage()]);
            return $this->error('Gebruiker aanmaken mislukt', 'SERVER_ERROR', [], 500);
        }
    }

    /**
     * Wijzig een gebruiker (naam, email, rol, actief status)
     */
    public function update(): Response
    {
        try {
            $actor = $this->requireRole('admin');
            $id = (int)$this->getRequest()->getParam('id');

            $db = Database::getInstance();
            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->unknownFieldsError(
                    $data,
                    ['name', 'email', 'password', 'current_password', 'role', 'is_active']
                )
            ) {
                return $unknownError;
            }

            // Vroege invoervalidatie via UserValidator (update = alle velden optioneel)
            $validator = new UserValidator(false);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

            // Check of gebruiker bestaat
            $checkStmt = $db->prepare(
                'SELECT id, email, role, is_active, password_hash FROM users WHERE id = :id LIMIT 1'
            );
            $checkStmt->execute([':id' => $id]);
            $existingUser = $checkStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$existingUser) {
                return $this->notFound('Gebruiker niet gevonden');
            }
            $guard = self::guardReason(
                (int) ($actor['user_id'] ?? 0) === $id,
                (string) $existingUser['role'],
                (bool) $existingUser['is_active'],
                $this->otherActiveAdmins($id),
                isset($data['role']) && is_string($data['role']) ? $data['role'] : null,
                isset($data['is_active']) ? (bool) $data['is_active'] : null,
                false
            );
            if ($guard !== null) {
                return $this->error($guard, 'LAST_ADMIN', [], 403);
            }

            // Bescherm hoofdbeheerder: rol en status mogen niet gewijzigd worden
            $protectedEmails = ['info@garagepro.local'];
            if (in_array(strtolower($existingUser['email']), $protectedEmails)) {
                if (isset($data['role']) && $data['role'] !== 'admin') {
                    return $this->error('De rol van de hoofdbeheerder kan niet gewijzigd worden', 'PROTECTED_USER', [], 403);
                }
                if (isset($data['is_active']) && !$data['is_active']) {
                    return $this->error('De hoofdbeheerder kan niet gedeactiveerd worden', 'PROTECTED_USER', [], 403);
                }
            }

            // Eigen wachtwoord wijzigen vereist het huidige wachtwoord
            // (re-auth): een gestolen access-token alleen is niet genoeg
            // om het account definitief over te nemen.
            $isSelf = (int) ($actor['user_id'] ?? 0) === $id;
            if ($isSelf && isset($data['password']) && !empty($data['password'])) {
                $current = is_string($data['current_password'] ?? null)
                    ? $data['current_password'] : '';
                if (
                    $current === ''
                    || !$this->auth->verifyPassword($current, (string) $existingUser['password_hash'])
                ) {
                    return $this->error(
                        'Huidig wachtwoord is verplicht en moet kloppen',
                        'REAUTH_REQUIRED',
                        [],
                        401
                    );
                }
            }
            // Wachtwoord/e-mail/rol/activatie: sessies intrekken +
            // token_version verhogen zodat ook access-JWTs dood zijn.
            $securityChanged = (isset($data['password']) && !empty($data['password']))
                || (isset($data['email']) && trim((string) $data['email']) !== $existingUser['email'])
                || (isset($data['role']) && $data['role'] !== $existingUser['role'])
                || (isset($data['is_active'])
                    && (bool) $data['is_active'] !== (bool) $existingUser['is_active']);

            // Bouw update query dynamisch
            $fields = [];
            $params = [':id' => $id];

            if (isset($data['name'])) {
                $fields[] = 'name = :name';
                $params[':name'] = trim($data['name']);
            }
            if (isset($data['email'])) {
                $email = trim($data['email']);
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    return $this->error('Ongeldig email adres', 'VALIDATION_ERROR', [], 422);
                }
                // Check voor duplicaat
                $dupStmt = $db->prepare('SELECT id FROM users WHERE email = :email AND id != :uid LIMIT 1');
                $dupStmt->execute([':email' => $email, ':uid' => $id]);
                if ($dupStmt->fetch()) {
                    return $this->error('Dit email adres is al in gebruik', 'DUPLICATE_EMAIL', [], 409);
                }
                $fields[] = 'email = :email';
                $params[':email'] = $email;
            }
            if (isset($data['role'])) {
                $allowedRoles = ['admin', 'monteur', 'receptie', 'boekhouding'];
                if (!in_array($data['role'], $allowedRoles)) {
                    return $this->error('Ongeldige rol', 'VALIDATION_ERROR', [], 422);
                }
                $fields[] = 'role = :role';
                $params[':role'] = $data['role'];
            }
            if (isset($data['is_active'])) {
                $fields[] = 'is_active = :is_active';
                $params[':is_active'] = $data['is_active'] ? 1 : 0;
            }
            if (isset($data['password']) && !empty($data['password'])) {
                $pw = $data['password'];
                if (strlen($pw) < 8) {
                    return $this->error('Wachtwoord moet minstens 8 tekens bevatten', 'VALIDATION_ERROR', [], 422);
                }
                if (!preg_match('/[A-Z]/', $pw)) {
                    return $this->error('Wachtwoord moet minstens 1 hoofdletter bevatten', 'VALIDATION_ERROR', [], 422);
                }
                if (!preg_match('/[0-9]/', $pw)) {
                    return $this->error('Wachtwoord moet minstens 1 cijfer bevatten', 'VALIDATION_ERROR', [], 422);
                }
                $fields[] = 'password_hash = :password_hash';
                $params[':password_hash'] = $this->auth->hashPassword($pw);
                // Door een ander gezet = tijdelijk (must-change in
                // productie); eigen wijziging heft de vlag op.
                $fields[] = 'must_change_password = :must_change';
                $params[':must_change'] = $isSelf ? 0 : 1;
            }

            if (empty($fields)) {
                return $this->error('Geen velden om te wijzigen', 'VALIDATION_ERROR', [], 422);
            }

            if ($securityChanged) {
                $fields[] = 'token_version = token_version + 1';
                if (isset($params[':password_hash'])) {
                    $fields[] = 'password_changed_at = NOW()';
                }
            }
            $fields[] = 'updated_at = NOW()';
            $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = :id';
            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            if ($securityChanged) {
                (new RefreshTokenService($db))->revokeAllForUser($id);
            }

            $this->getLogger()->info('Gebruiker gewijzigd door admin', ['user_id' => $id]);

            return $this->success(['message' => 'Gebruiker bijgewerkt']);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->unauthorized($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            return $this->forbidden($e->getMessage());
        } catch (\Exception $e) {
            $this->getLogger()->error('Gebruiker wijzigen mislukt', ['error' => $e->getMessage()]);
            return $this->error('Gebruiker wijzigen mislukt', 'SERVER_ERROR', [], 500);
        }
    }

    /**
     * Verwijder een gebruiker (deactiveer, niet echt verwijderen)
     */
    public function destroy(): Response
    {
        try {
            $currentUser = $this->requireRole('admin');
            $id = (int)$this->getRequest()->getParam('id');

            $db = Database::getInstance();

            $checkStmt = $db->prepare(
                'SELECT id, email, role, is_active FROM users WHERE id = :id LIMIT 1'
            );
            $checkStmt->execute([':id' => $id]);
            $user = $checkStmt->fetch(\PDO::FETCH_ASSOC);

            if (!$user) {
                return $this->notFound('Gebruiker niet gevonden');
            }
            $guard = self::guardReason(
                (int) ($currentUser['user_id'] ?? 0) === $id,
                (string) $user['role'],
                (bool) $user['is_active'],
                $this->otherActiveAdmins($id),
                null,
                null,
                true
            );
            if ($guard !== null) {
                return $this->error($guard, 'LAST_ADMIN', [], 403);
            }

            // Bescherm de hoofdbeheerder — Jordy mag nooit verwijderd worden
            if (strtolower($user['email']) === 'info@garagepro.local') {
                return $this->error('De hoofdbeheerder kan niet verwijderd worden', 'PROTECTED_USER', [], 403);
            }

            (new RefreshTokenService($db))->revokeAllForUser($id);
            // Echt verwijderen uit de database
            $stmt = $db->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute([':id' => $id]);

            $this->getLogger()->info('Gebruiker verwijderd door admin', [
                'user_id' => $id,
                'email' => $user['email'],
            ]);

            return $this->success(['message' => 'Gebruiker verwijderd']);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->unauthorized($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            return $this->forbidden($e->getMessage());
        } catch (\Exception $e) {
            $this->getLogger()->error('Gebruiker verwijderen mislukt', ['error' => $e->getMessage()]);
            return $this->error('Gebruiker verwijderen mislukt', 'SERVER_ERROR', [], 500);
        }
    }
}
