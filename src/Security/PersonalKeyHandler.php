<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\UserRepository;
use App\Service\Api\PersonalKeys;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\AccessToken\AccessTokenExtractorInterface;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final readonly class PersonalKeyHandler implements AccessTokenHandlerInterface, AccessTokenExtractorInterface
{
    public function __construct(private PersonalKeys $keys, private UserRepository $users)
    {
    }

    public function extractAccessToken(Request $request): ?string
    {
        $header = (string) $request->headers->get('Authorization');
        return preg_match('/\ABearer ([^\s]{1,128})\z/i', $header, $match) ? $match[1] : 'invalid';
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $key = $this->keys->lookup($accessToken);
        $user = $key ? $this->users->find((int) $key['owner_id']) : null;
        $valid = $key && $key['revoked'] === null && (int) $key['expires'] > time()
            && $user !== null && PersonalKeys::active($user)
            && $user->getEtablissement()?->getId() === (int) $key['school']
            && $this->keys->enabled((int) $key['school']);
        $id = (int) ($key['id'] ?? 0);
        $accepted = $this->keys->record($id, $valid);
        if (!$valid) {
            throw new BadCredentialsException('Accès refusé.');
        }
        if (!$accepted) {
            throw new TooManyRequestsHttpException(60, 'Quota temporairement atteint.');
        }

        // Never propagate the owner's web roles to this diagnostic route.
        return new UserBadge('pat-'.$id, static fn (string $name) => new InMemoryUser($name, null, ['ROLE_KEY_CHECK']));
    }
}
