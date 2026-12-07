<?php declare(strict_types=1);

namespace GuestPrivate;

// Common may be installed but not registered in autoloader, in particular
// during upgrade. So dynamically register all classes of the module.
if (!defined('COMMON_PSR4_FALLBACK')) {
    foreach ([
        OMEKA_PATH . '/modules/Common/src',
        OMEKA_PATH . '/composer-addons/modules/Common/src',
        dirname(__DIR__) . '/Common/src',
    ] as $commonSrc) {
        if (file_exists($commonSrc . '/TraitModule.php')) {
            define('COMMON_PSR4_FALLBACK', $commonSrc);
            spl_autoload_register(static function ($class): void {
                if (str_starts_with($class, 'Common\\')) {
                    $file = COMMON_PSR4_FALLBACK . '/' . strtr(substr($class, 7), '\\', '/') . '.php';
                    if (file_exists($file)) {
                        require_once $file;
                    }
                }
            });
            break;
        }
    }
}

use Common\TraitModule;
use GuestPrivate\Permissions\Acl as GuestPrivateAcl;
use Laminas\EventManager\Event;
use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\Mvc\MvcEvent;
use Laminas\ServiceManager\ServiceLocatorInterface;
use Omeka\Module\AbstractModule;

/**
 * Guest Private.
 *
 * @copyright Daniel Berthereau, 2023-2026
 * @license http://www.cecill.info/licences/Licence_CeCILL_V2.1-en.txt
 */
class Module extends AbstractModule
{
    use TraitModule;

    const NAMESPACE = __NAMESPACE__;

    public function install(ServiceLocatorInterface $services)
    {
        // Required during install because the role is set in config.
        require_once __DIR__ . '/src/Permissions/Acl.php';

        /** @var \Doctrine\DBAL\Connection $connection */
        $connection = $services->get('Omeka\Connection');
        $connection->executeStatement('DELETE FROM `module` WHERE `id` = "GuestPrivateRole";');

        $this->installAuto($services);
    }

    protected function preInstall(): void
    {
        $services = $this->getServiceLocator();
        $translator = $services->get('MvcTranslator');

        if (!method_exists($this, 'checkModuleActiveVersion') || !$this->checkModuleActiveVersion('Common', '3.4.98')) {
            $message = new \Omeka\Stdlib\Message(
                $translator->translate('The module %1$s should be upgraded to version %2$s or later.'), // @translate
                'Common', '3.4.98'
            );
            throw new \Omeka\Module\Exception\ModuleCannotInstallException((string) $message);
        }
    }

    protected function preUpgrade(?string $oldVersion, ?string $newVersion): void
    {
        // Required during upgrade because the role is set in config.
        require_once __DIR__ . '/src/Permissions/Acl.php';
    }

    public function onBootstrap(MvcEvent $event)
    {
        parent::onBootstrap($event);

        /** @var \Omeka\Permissions\Acl $acl */
        $services = $this->getServiceLocator();
        $acl = $services->get('Omeka\Acl');

        // The private site role can see all sites and pages, public or private,
        // but not the private resources.

        // Other modules can add the same role for easier management.
        if (!$acl->hasRole(GuestPrivateAcl::ROLE_GUEST_PRIVATE_SITE)) {
            $acl->addRole(GuestPrivateAcl::ROLE_GUEST_PRIVATE_SITE);
        }

        $acl
            ->addRoleLabel(GuestPrivateAcl::ROLE_GUEST_PRIVATE_SITE, 'Guest private site'); // @translate
        $acl
            ->deny(
                [GuestPrivateAcl::ROLE_GUEST_PRIVATE_SITE],
                [
                    'Omeka\Controller\SiteAdmin\Index',
                    'Omeka\Controller\SiteAdmin\Page',
                ]
            )
            ->allow(
                [GuestPrivateAcl::ROLE_GUEST_PRIVATE_SITE],
                [
                    \Omeka\Entity\Site::class,
                ],
                [
                    'read',
                    'view-all',
                ]
            )
            ->allow(
                [GuestPrivateAcl::ROLE_GUEST_PRIVATE_SITE],
                [\Omeka\Entity\SitePage::class],
                [
                    'read',
                    'view-all',
                ]
            )
        ;

        if (!$acl->hasRole(GuestPrivateAcl::ROLE_GUEST_PRIVATE)) {
            $acl->addRole(GuestPrivateAcl::ROLE_GUEST_PRIVATE);
        }
        $acl
            ->addRoleLabel(GuestPrivateAcl::ROLE_GUEST_PRIVATE, 'Guest private'); // @translate
        $acl
            ->deny(
                [GuestPrivateAcl::ROLE_GUEST_PRIVATE],
                [
                    'Omeka\Controller\SiteAdmin\Index',
                    'Omeka\Controller\SiteAdmin\Page',
                ]
            )
            ->allow(
                [GuestPrivateAcl::ROLE_GUEST_PRIVATE],
                [
                    \Omeka\Entity\Resource::class,
                    \Omeka\Entity\Site::class,
                    \Omeka\Entity\SitePage::class,
                    \Omeka\Entity\Value::class,
                    \Omeka\Entity\ValueAnnotation::class,
                ],
                [
                    'read',
                    'view-all',
                ]
            )
        ;
    }

    public function attachListeners(SharedEventManagerInterface $sharedEventManager): void
    {
        $sharedEventManager->attach(
            '*',
            'user.login',
            [$this, 'handleUserLogin']
        );

        $sharedEventManager->attach(
            \Omeka\Form\SettingForm::class,
            'form.add_elements',
            [$this, 'handleMainSettings']
        );
    }

    /**
     * @see https://github.com/omeka/omeka-s/pull/1961
     * @uses \Guest\Mvc\Controller\Plugin\UserRedirectUrl
     *
     * Copy :
     * @see \Guest\Module::handleUserLogin()
     * @see \GuestPrivate\Module::handleUserLogin()
     */
    public function handleUserLogin(Event $event): void
    {
        $userRedirectUrl = $this->getServiceLocator()->get('ControllerPluginManager')->get('userRedirectUrl');
        $userRedirectUrl();
    }
}
