<?php

declare(strict_types=1);

namespace App\Tests\Integration\Form;

use App\Classes\Ldap;
use App\Classes\Mailer;
use App\DTO\LdapLookupResult;
use App\Entity\Etablissement;
use App\Entity\User;
use App\Form\Type\InlineCreateEntitySelectType;
use App\Tests\Support\DatabaseTrait;
use App\Tests\Support\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Twig\Environment;

final class InlineCreateEntitySelectTypeTest extends TestCase
{
    use DatabaseTrait;

    public function testSubmittingUnknownOrInvalidUserEmailDoesNotPersistUserWithoutUsername(): void
    {
        $ldapMock = $this->createStub(Ldap::class);
        $ldapMock->method('lookupUser')->willReturn(LdapLookupResult::notFound('inconnu@univ-reims.fr'));
        $ldapMock->method('getDatas')->willReturn(null);
        $ldapMock->method('emailExists')->willReturn(false);
        self::getContainer()->set(Ldap::class, $ldapMock);

        /** @var FormFactoryInterface $formFactory */
        $formFactory = $this->getService(FormFactoryInterface::class);
        /** @var Environment $twig */
        $twig = $this->getService(Environment::class);

        $form = $formFactory->createNamedBuilder('test_inline_user', FormType::class)
            ->add('user', InlineCreateEntitySelectType::class, [
                'class' => User::class,
                'required' => false,
            ])
            ->getForm();

        $form->submit([
            'user' => [
                'new' => 'inconnu@univ-reims.fr',
            ],
        ]);

        self::assertTrue($form->isSubmitted());
        self::assertFalse($form->isValid());
        self::assertGreaterThan(0, $form->get('user')->get('new')->getErrors()->count());

        $persistedUser = $this->entityManager->getRepository(User::class)->findOneBy([
            'email' => 'inconnu@univ-reims.fr',
        ]);
        self::assertNull($persistedUser);

        $template = $twig->createTemplate('
            {% form_theme form "communs/form_theme_v2.html.twig" %}
            {{ form_row(form.user) }}
        ');
        $html = $template->render(['form' => $form->createView()]);

        self::assertStringContainsString('inconnu@univ-reims.fr', $html);
        self::assertStringContainsString('Aucun compte trouvé dans le LDAP', $html);
        self::assertStringNotContainsString('input-field hidden', $html);
    }

    public function testSubmittingValidLdapUserEmailCreatesUserWithUsername(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $email = 'jean.dupont.' . $suffix . '@univ-reims.fr';
        $username = 'jdupont_' . $suffix;

        $ldapMock = $this->createStub(Ldap::class);
        $ldapMock->method('lookupUser')->willReturn(LdapLookupResult::ok([
            'username' => $username,
            'nom' => 'Dupont',
            'prenom' => 'Jean',
            'email' => $email,
        ]));
        $ldapMock->method('getDatas')->willReturn([
            'username' => $username,
            'nom' => 'Dupont',
            'prenom' => 'Jean',
            'email' => $email,
        ]);
        $ldapMock->method('emailExists')->willReturn(true);
        self::getContainer()->set(Ldap::class, $ldapMock);

        /** @var FormFactoryInterface $formFactory */
        $formFactory = $this->getService(FormFactoryInterface::class);

        $form = $formFactory->createNamedBuilder('test_inline_user', FormType::class)
            ->add('user', InlineCreateEntitySelectType::class, [
                'class' => User::class,
                'required' => false,
            ])
            ->getForm();

        $form->submit([
            'user' => [
                'new' => $email,
            ],
        ]);

        self::assertTrue($form->isSubmitted());
        self::assertTrue($form->isValid());

        $selectedUser = $form->get('user')->getData();
        self::assertInstanceOf(User::class, $selectedUser);
        self::assertSame($username, $selectedUser->getUsername());
        self::assertSame($email, $selectedUser->getEmail());
    }

    public function testSubmittingExternalUserEmailCreatesLocalUserWithoutLdap(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $email = 'claire.martin.' . $suffix . '@organisme-externe.fr';

        $ldapMock = $this->createMock(Ldap::class);
        $ldapMock->expects(self::never())->method('lookupUser');
        $ldapMock->expects(self::never())->method('getDatas');
        $ldapMock->expects(self::never())->method('emailExists');
        self::getContainer()->set(Ldap::class, $ldapMock);

        /** @var FormFactoryInterface $formFactory */
        $formFactory = $this->getService(FormFactoryInterface::class);

        $form = $formFactory->createNamedBuilder('test_inline_user', FormType::class)
            ->add('user', InlineCreateEntitySelectType::class, [
                'class' => User::class,
                'required' => false,
            ])
            ->getForm();

        $form->submit([
            'user' => [
                'new' => $email,
                'nom' => 'Martin',
                'prenom' => 'Claire',
            ],
        ]);

        self::assertTrue($form->isSubmitted());
        self::assertTrue($form->isValid());

        $selectedUser = $form->get('user')->getData();
        self::assertInstanceOf(User::class, $selectedUser);
        self::assertSame($email, $selectedUser->getEmail());
        self::assertSame($email, $selectedUser->getUsername());
        self::assertSame('MARTIN', $selectedUser->getNom());
        self::assertSame('Claire', $selectedUser->getPrenom());
        self::assertNull($selectedUser->getPassword());
        self::assertFalse($selectedUser->isEnable());
    }

    public function testSubmittingExternalUserEmailWithSendAccessEmailSetsTemporaryPasswordAndSendsEmail(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $email = 'paul.bernard.' . $suffix . '@entreprise-ext.fr';

        $ldapMock = $this->createStub(Ldap::class);
        self::getContainer()->set(Ldap::class, $ldapMock);

        $mailerMock = $this->createMock(Mailer::class);
        $mailerMock->expects(self::once())->method('initEmail');
        $mailerMock->expects(self::once())
            ->method('setTemplate')
            ->with(
                'mails/user/acces_ajoute_externe.html.twig',
                self::callback(static fn(array $ctx): bool => ($ctx['user'] ?? null) instanceof User && is_string($ctx['password'] ?? null) && $ctx['password'] !== '')
            );
        $mailerMock->expects(self::once())
            ->method('sendMessage')
            ->with([$email], '[ORéOF] Vos accès ORéOF');
        self::getContainer()->set(Mailer::class, $mailerMock);

        /** @var FormFactoryInterface $formFactory */
        $formFactory = $this->getService(FormFactoryInterface::class);

        $form = $formFactory->createNamedBuilder('test_inline_user', FormType::class)
            ->add('user', InlineCreateEntitySelectType::class, [
                'class' => User::class,
                'required' => false,
            ])
            ->getForm();

        $form->submit([
            'user' => [
                'new' => $email,
                'nom' => 'Bernard',
                'prenom' => 'Paul',
                'sendAccessEmail' => '1',
            ],
        ]);

        self::assertTrue($form->isSubmitted());
        self::assertTrue($form->isValid());

        $selectedUser = $form->get('user')->getData();
        self::assertInstanceOf(User::class, $selectedUser);
        self::assertNotNull($selectedUser->getPassword());
        self::assertTrue($selectedUser->isEnable());
        self::assertTrue($selectedUser->isIsValideAdministration());
    }

    public function testSubmittingExternalEmailWithoutNomAndPrenomFailsValidationWithoutLdapError(): void
    {
        $email = 'incomplet.' . bin2hex(random_bytes(4)) . '@externe.fr';

        $ldapMock = $this->createMock(Ldap::class);
        $ldapMock->expects(self::never())->method('emailExists');
        self::getContainer()->set(Ldap::class, $ldapMock);

        /** @var FormFactoryInterface $formFactory */
        $formFactory = $this->getService(FormFactoryInterface::class);
        /** @var Environment $twig */
        $twig = $this->getService(Environment::class);

        $form = $formFactory->createNamedBuilder('test_inline_user', FormType::class)
            ->add('user', InlineCreateEntitySelectType::class, [
                'class' => User::class,
                'required' => false,
            ])
            ->getForm();

        $form->submit([
            'user' => [
                'new' => $email,
                'nom' => '',
                'prenom' => '',
            ],
        ]);

        self::assertTrue($form->isSubmitted());
        self::assertFalse($form->isValid());
        self::assertCount(0, $form->get('user')->get('new')->getErrors());
        self::assertGreaterThan(0, $form->get('user')->get('nom')->getErrors()->count());
        self::assertGreaterThan(0, $form->get('user')->get('prenom')->getErrors()->count());

        $persistedUser = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertNull($persistedUser);

        $template = $twig->createTemplate('
            {% form_theme form "communs/form_theme_v2.html.twig" %}
            {{ form_row(form.user) }}
        ');
        $html = $template->render(['form' => $form->createView()]);

        self::assertStringNotContainsString('Aucun compte trouvé dans le LDAP', $html);
        self::assertStringContainsString('Le nom est obligatoire pour créer un compte externe.', $html);
        self::assertStringContainsString('Le prénom est obligatoire pour créer un compte externe.', $html);
        self::assertStringNotContainsString('data-inline-create-target="externalPanel" class="hidden', $html);
    }

    public function testSubmittingExistingExternalUserEmailReusesExistingUser(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $email = 'existant.' . $suffix . '@externe.fr';

        $existing = new User();
        $existing->setEmail($email);
        $existing->setUsername($email);
        $existing->setNom('EXISTANT');
        $existing->setPrenom('Luc');
        $existing->setPassword('keep-existing-hash');
        $this->persist($existing);

        /** @var FormFactoryInterface $formFactory */
        $formFactory = $this->getService(FormFactoryInterface::class);

        $form = $formFactory->createNamedBuilder('test_inline_user', FormType::class)
            ->add('user', InlineCreateEntitySelectType::class, [
                'class' => User::class,
                'required' => false,
            ])
            ->getForm();

        $form->submit([
            'user' => [
                'new' => strtoupper($email),
                'nom' => 'Autre',
                'prenom' => 'Autre',
                'sendAccessEmail' => '1',
            ],
        ]);

        self::assertTrue($form->isSubmitted());
        self::assertTrue($form->isValid());

        $selectedUser = $form->get('user')->getData();
        self::assertInstanceOf(User::class, $selectedUser);
        self::assertSame($existing->getId(), $selectedUser->getId());
        self::assertSame('keep-existing-hash', $selectedUser->getPassword());
    }

    public function testCustomEstablishmentDomainDrivesLdapCheckVsExternalCreation(): void
    {
        $etablissement = $this->entityManager->getRepository(Etablissement::class)->findOneBy([]);
        if ($etablissement === null) {
            $etablissement = (new Etablissement())->setLibelle('Etablissement Test');
            $this->entityManager->persist($etablissement);
        }
        $etablissement->setDomaine('mon-etab.fr');
        $this->entityManager->flush();

        $ldapMock = $this->createStub(Ldap::class);
        $ldapMock->method('emailExists')->willReturn(false);
        $ldapMock->method('getDatas')->willReturn(null);
        self::getContainer()->set(Ldap::class, $ldapMock);

        /** @var FormFactoryInterface $formFactory */
        $formFactory = $this->getService(FormFactoryInterface::class);

        // 1) Adresse du domaine configuré (@mon-etab.fr) absente du LDAP -> rejetée
        $formInternal = $formFactory->createNamedBuilder('test_inline_internal', FormType::class)
            ->add('user', InlineCreateEntitySelectType::class, [
                'class' => User::class,
                'required' => false,
            ])
            ->getForm();

        $formInternal->submit([
            'user' => [
                'new' => 'inconnu@mon-etab.fr',
            ],
        ]);
        self::assertFalse($formInternal->isValid());
        self::assertGreaterThan(0, $formInternal->get('user')->get('new')->getErrors()->count());

        // 2) Adresse @univ-reims.fr devient externe lorsque le domaine configuré est @mon-etab.fr
        $suffix = bin2hex(random_bytes(4));
        $externalEmail = 'marie.lefevre.' . $suffix . '@univ-reims.fr';

        $formExternal = $formFactory->createNamedBuilder('test_inline_external', FormType::class)
            ->add('user', InlineCreateEntitySelectType::class, [
                'class' => User::class,
                'required' => false,
            ])
            ->getForm();

        $formExternal->submit([
            'user' => [
                'new' => $externalEmail,
                'nom' => 'Lefevre',
                'prenom' => 'Marie',
            ],
        ]);

        self::assertTrue($formExternal->isValid());
        $selectedUser = $formExternal->get('user')->getData();
        self::assertInstanceOf(User::class, $selectedUser);
        self::assertSame($externalEmail, $selectedUser->getUsername());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();
    }

    protected function tearDown(): void
    {
        $this->tearDownDatabase();
        parent::tearDown();
    }
}
