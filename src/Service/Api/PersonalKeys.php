<?php

declare(strict_types=1);

namespace App\Service\Api;

use App\Entity\User;
use Doctrine\DBAL\Connection;

final readonly class PersonalKeys
{
    public const LIMIT = 30;
    public const DAYS = [7, 30, 90];

    public function __construct(private Connection $db)
    {
    }

    public static function active(User $user): bool
    {
        return $user->isEnable() === true && !$user->isIsDeleted()
            && $user->getId() !== null && $user->getEtablissement()?->getId() !== null;
    }

    public function enabled(int $school): bool
    {
        return (bool) $this->db->fetchOne('SELECT enabled FROM pat_policy WHERE school = ?', [$school]);
    }

    public function configure(int $school, bool $enabled): void
    {
        $this->db->executeStatement(
            'INSERT INTO pat_policy (school, enabled) VALUES (?, ?) ON DUPLICATE KEY UPDATE enabled = ?',
            [$school, (int) $enabled, (int) $enabled]
        );
    }

    public function issue(int $school, int $owner, string $label, int $days): ?string
    {
        if (!preg_match('/\A[\pL\pN][\pL\pN ._()\-]{0,59}\z/u', $label) || !in_array($days, self::DAYS, true)) {
            return null;
        }

        return $this->db->transactional(function () use ($school, $owner, $label, $days): ?string {
            $enabled = $this->db->fetchOne('SELECT enabled FROM pat_policy WHERE school = ? FOR UPDATE', [$school]);
            $now = time();
            if (!$enabled || (int) $this->db->fetchOne(
                'SELECT COUNT(*) FROM pat_key WHERE school = ? AND owner_id = ? AND revoked IS NULL AND expires > ?',
                [$school, $owner, $now]
            ) >= 5) {
                return null;
            }

            $secret = 'oreof_pat_'.bin2hex(random_bytes(32));
            $this->db->insert('pat_key', [
                'school' => $school, 'owner_id' => $owner, 'label' => $label,
                'digest' => hash('sha256', $secret), 'created' => $now, 'expires' => $now + 86400 * $days,
            ]);

            return $secret;
        });
    }

    public function revoke(int $school, int $actor, int $id, bool $admin): void
    {
        $sql = 'UPDATE pat_key SET revoked = ?, revoked_by = ? WHERE school = ? AND id = ? AND revoked IS NULL';
        $params = [time(), $actor, $school, $id];
        if (!$admin) {
            $sql .= ' AND owner_id = ?';
            $params[] = $actor;
        }
        $this->db->executeStatement($sql, $params);
    }

    public function lookup(#[\SensitiveParameter] string $secret): array|false
    {
        if (!preg_match('/\Aoreof_pat_[a-f0-9]{64}\z/', $secret)) {
            return false;
        }

        return $this->db->fetchAssociative(
            'SELECT id, school, owner_id, revoked, expires FROM pat_key WHERE digest = ?',
            [hash('sha256', $secret)]
        );
    }

    // One row per minute and key. Zero is reserved for unidentifiable credentials.
    public function record(int $id, bool $allowed): bool
    {
        return $this->db->transactional(function () use ($id, $allowed): bool {
            $bucket = intdiv(time(), 60);
            $args = [$id, $bucket];
            $this->db->executeStatement(
                'INSERT INTO pat_usage (key_id, bucket, attempts) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE attempts = attempts + 1', $args
            );
            $count = (int) $this->db->fetchOne('SELECT attempts FROM pat_usage WHERE key_id = ? AND bucket = ?', $args);
            if (!$allowed || $count > self::LIMIT) {
                $counter = $allowed ? 'limited' : 'denied';
                $this->db->executeStatement("UPDATE pat_usage SET $counter = $counter + 1 WHERE key_id = ? AND bucket = ?", $args);
                return false;
            }
            $this->db->update('pat_key', ['last_used' => time()], ['id' => $id]);

            return true;
        });
    }

    public function dashboard(int $school, ?int $owner, int $page): array
    {
        $params = [intdiv(time(), 60) - 1439, $school];
        $filter = '';
        if ($owner !== null) {
            $filter = ' AND k.owner_id = ?';
            $params[] = $owner;
        }
        return $this->db->fetchAllAssociative(
            'SELECT k.id, k.label, k.expires, k.revoked, k.last_used, k.owner_id, u.username,
                COALESCE(SUM(a.attempts),0) AS calls, COALESCE(SUM(a.denied),0) AS refus,
                COALESCE(SUM(a.limited),0) AS throttled, COALESCE(MAX(a.attempts),0) AS peak
             FROM pat_key k JOIN `user` u ON u.id = k.owner_id
             LEFT JOIN pat_usage a ON a.key_id = k.id AND a.bucket >= ?
             WHERE k.school = ?'.$filter.'
             GROUP BY k.id, k.label, k.expires, k.revoked, k.last_used, k.owner_id, u.username
             ORDER BY throttled DESC, refus DESC, calls DESC, k.id DESC LIMIT 51 OFFSET '.(50 * max(0, $page - 1)),
            $params
        );
    }

    public function anonymousFailures(): int
    {
        return (int) $this->db->fetchOne(
            'SELECT SUM(denied) FROM pat_usage WHERE key_id = 0 AND bucket >= ?', [intdiv(time(), 60) - 1439]
        );
    }

    public function purge(): void
    {
        $this->db->executeStatement('DELETE FROM pat_usage WHERE bucket < ?', [intdiv(time(), 60) - 1439]);
    }
}
