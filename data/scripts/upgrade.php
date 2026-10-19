<?php declare(strict_types=1);

namespace GuestPrivate;

/**
 * @var Module $this
 * @var \Laminas\ServiceManager\ServiceLocatorInterface $services
 * @var string $newVersion
 * @var string $oldVersion
 */

$plugins = $services->get('ControllerPluginManager');
$settings = $services->get('Omeka\Settings');
$translate = $plugins->get('translate');
$messenger = $plugins->get('messenger');

if (!method_exists($this, 'checkModuleActiveVersion') || !$this->checkModuleActiveVersion('Common', '3.4.94')) {
    $message = new \Omeka\Stdlib\Message(
        $translate('The module %1$s should be upgraded to version %2$s or later.'), // @translate
        'Common', '3.4.94'
    );
    $messenger->addError($message);
    throw new \Omeka\Module\Exception\ModuleCannotInstallException((string) $translate('Missing requirement. Unable to upgrade.')); // @translate
}

if (version_compare((string) $oldVersion, '3.4.8', '<')
    && $settings->get('guestprivate_disable_public_api') !== null
) {
    // The checkbox to disable public and local api became a radio to restrict
    // each api separately.
    $settings->set('guestprivate_restrict_api', $settings->get('guestprivate_disable_public_api') ? 'all' : '');
    $settings->delete('guestprivate_disable_public_api');
}
