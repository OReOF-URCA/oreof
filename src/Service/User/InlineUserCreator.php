<?php

declare(strict_types=1);

namespace App\Service\User;

use App\Classes\Mailer;
use App\Entity\Etablissement;
use App\Entity\User;
use App\Repository\EtablissementRepository;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class InlineUserCreator
{
    private const PASSWORD_ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789#!?&@';

    public function __construct(
        private EtablissementRepository     $etablissementRepository,
        private UserRepository              $userRepository,
        private UserPasswordHasherInterface $passwordHasher,
        private Mailer                      $mailer,
        private ?LoggerInterface            $logger = null,
    )
    {
    }

    public function isEstablishmentEmail(string $email): bool
    {
        $normalized = mb_strtolower(trim($email), 'UTF-8');
        if ($normalized === '' || !filter_var($normalized, \FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $atPos = strrpos($normalized, '@');
        if ($atPos === false) {
            return false;
        }

        $emailDomain = '@' . substr($normalized, $atPos + 1);

        return $emailDomain === $this->getEstablishmentDomain();
    }

    public function getEstablishmentDomain(): string
    {
        $etablissement = $this->etablissementRepository->findOneBy([]);
        $domaine = $etablissement?->getDomaine();

        return ($domaine !== null && $domaine !== '') ? $domaine : Etablissement::DEFAULT_DOMAINE;
    }

    /**
     * Déduit un couple nom / prénom probable à partir de la partie locale d'une adresse email.
     *
     * @return array{nom: string, prenom: string}
     */
    public function deduceNameFromEmail(string $email): array
    {
        $trimmed = trim($email);
        $atPos = strpos($trimmed, '@');
        $local = $atPos !== false ? substr($trimmed, 0, $atPos) : $trimmed;

        $plusPos = strpos($local, '+');
        if ($plusPos !== false) {
            $local = substr($local, 0, $plusPos);
        }

        $rawParts = preg_split('/[._]+/', $local) ?: [];
        $parts = array_values(array_filter($rawParts, static fn(string $part): bool => trim($part) !== ''));

        if (count($parts) === 1 && str_contains($parts[0], '-')) {
            $hyphenParts = preg_split('/-+/', $parts[0]) ?: [];
            $parts = array_values(array_filter($hyphenParts, static fn(string $part): bool => trim($part) !== ''));
        }

        $cleanParts = [];
        foreach ($parts as $part) {
            $cleaned = preg_replace('/\d+$/', '', trim($part));
            if ($cleaned !== null && $cleaned !== '') {
                $cleanParts[] = $cleaned;
            }
        }

        if (count($cleanParts) >= 2) {
            $rawPrenom = array_shift($cleanParts);
            $rawNom = implode(' ', $cleanParts);

            return [
                'nom' => mb_substr(self::formatNom($rawNom), 0, 50, 'UTF-8'),
                'prenom' => mb_substr(self::formatPrenom($rawPrenom), 0, 50, 'UTF-8'),
            ];
        }

        if (count($cleanParts) === 1) {
            return [
                'nom' => mb_substr(self::formatNom($cleanParts[0]), 0, 50, 'UTF-8'),
                'prenom' => '',
            ];
        }

        return ['nom' => '', 'prenom' => ''];
    }

    private static function formatNom(string $raw): string
    {
        return mb_strtoupper(trim($raw), 'UTF-8');
    }

    private static function formatPrenom(string $raw): string
    {
        $lower = mb_strtolower(trim($raw), 'UTF-8');
        $segments = explode('-', $lower);
        $formatted = array_map(static function (string $segment): string {
            if ($segment === '') {
                return '';
            }

            return mb_strtoupper(mb_substr($segment, 0, 1, 'UTF-8'), 'UTF-8')
                . mb_substr($segment, 1, null, 'UTF-8');
        }, $segments);

        return implode('-', $formatted);
    }

    public function createExternalUser(string $email, string $nom, string $prenom, bool $sendAccessEmail): User
    {
        $normalizedEmail = mb_strtolower(trim($email), 'UTF-8');
        $existing = $this->findExistingByEmail($normalizedEmail);
        if ($existing !== null) {
            return $existing;
        }

        $user = new User();
        $user->setEmail($normalizedEmail);
        $user->setUsername(mb_substr($normalizedEmail, 0, 180, 'UTF-8'));
        $user->setNom(mb_substr(trim($nom), 0, 50, 'UTF-8'));
        $user->setPrenom(mb_substr(trim($prenom), 0, 50, 'UTF-8'));

        $plainPassword = null;
        if ($sendAccessEmail) {
            $plainPassword = $this->generateTemporaryPassword();
            $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
            $user->setIsEnable(true);
            $user->setIsValideAdministration(true);
            $user->setDateValideAdministration(new \DateTime());
        } else {
            $user->setPassword(null);
            $user->setIsEnable(false);
            $user->setIsValideAdministration(false);
        }

        $this->userRepository->save($user, true);

        if ($sendAccessEmail && $plainPassword !== null) {
            try {
                $this->mailer->initEmail();
                $this->mailer->setTemplate(
                    'mails/user/acces_ajoute_externe.html.twig',
                    [
                        'user' => $user,
                        'password' => $plainPassword,
                    ]
                );
                $this->mailer->sendMessage([(string)$user->getEmail()], '[ORéOF] Vos accès ORéOF');
            } catch (TransportExceptionInterface $e) {
                $this->logger?->error('Erreur lors de l\'envoi de l\'email d\'accès ORéOF pour le compte externe.', [
                    'email' => $user->getEmail(),
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        return $user;
    }

    public function findExistingByEmail(string $email): ?User
    {
        $normalized = mb_strtolower(trim($email), 'UTF-8');
        if ($normalized === '') {
            return null;
        }

        return $this->userRepository->createQueryBuilder('u')
            ->andWhere('LOWER(u.email) = :val OR LOWER(u.username) = :val')
            ->setParameter('val', $normalized)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function generateTemporaryPassword(int $length = 12): string
    {
        $maxIndex = strlen(self::PASSWORD_ALPHABET) - 1;
        $password = '';
        for ($i = 0; $i < $length; ++$i) {
            $password .= self::PASSWORD_ALPHABET[random_int(0, $maxIndex)];
        }

        return $password;
    }
}
