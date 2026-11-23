<?php
/**
 * Reproducible shop configuration for the Playwright browser suite.
 *
 * Run inside the web container as www-data (script is piped through stdin, nothing to mount):
 *
 *   docker exec -i -u www-data vm-parcellocker-test-web-1 php -- mode=token csp=off < tests/browser/setup-shop.php
 *
 * Arguments (key=value, all optional):
 *   mode=token|manual   token: method gets INPOST_TOKEN from the container env; manual: empty token
 *   sandbox=1|0         GeoWidget sandbox flag (default: INPOST_SANDBOX env, else 1)
 *   country=170|none    restrict the method to this VM country id (default 170 = Poland)
 *   limit=0|N           nbproducts_stop (default 1: method disappears when cart quantity > 1)
 *   csp=off|strict      Joomla "System - HTTP Headers" CSP (site client, enforce mode, nonce)
 *   cspscript=<hosts>   extra space-separated hosts added to script-src (strict mode)
 *   cspstyle=<hosts>    extra space-separated hosts added to style-src (strict mode)
 *
 * The token is never printed.
 */

declare(strict_types=1);

$args = ['mode' => 'token', 'country' => '170', 'limit' => '1', 'csp' => 'off', 'cspscript' => '', 'cspstyle' => ''];
foreach (array_slice($argv, 1) as $a) {
    if (strpos($a, '=') !== false) {
        [$k, $v] = explode('=', $a, 2);
        $args[$k] = $v;
    }
}
if (!isset($args['sandbox'])) {
    $envSandbox = getenv('INPOST_SANDBOX');
    $args['sandbox'] = ($envSandbox === false || $envSandbox === '') ? '1' : (string) (int) $envSandbox;
}

define('_JEXEC', 1);
define('JPATH_BASE', '/var/www/html');
require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session as CmsSession;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Console\Application as ConsoleApplication;
use Joomla\Database\DatabaseInterface;
use Joomla\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(CmsSession::class, 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');
$app = $container->get(ConsoleApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();
$adminUser = $container->get(UserFactoryInterface::class)->loadUserByUsername('admin');
$app->loadIdentity($adminUser);
$app->getSession()->set('user', $adminUser);
PluginHelper::importPlugin('behaviour');

/** @var DatabaseInterface $db */
$db = $container->get(DatabaseInterface::class);

if (!defined('VMPATH_ROOT')) {
    define('VMPATH_ROOT', JPATH_BASE);
}
require_once JPATH_BASE . '/administrator/components/com_virtuemart/helpers/vmdefines.php';
vmDefines::defines('administrator', JPATH_BASE);
if (!class_exists('VmConfig')) {
    require_once JPATH_BASE . '/administrator/components/com_virtuemart/helpers/config.php';
}

// 1. VirtueMart: AJAX cart, guests allowed, no TOS checkbox.
VmConfig::loadConfig(true);
VmConfig::set('oncheckout_ajax', '1');
VmConfig::set('oncheckout_only_registered', '0');
VmConfig::set('agree_to_tos_onorder', '0');
VmConfig::updateDbEntry();

// 1b. The sample data ships with (almost) all countries unpublished; the guest cart can only pick published ones.
if ($args['country'] !== 'none') {
    $db->setQuery(
        $db->getQuery(true)
            ->update($db->quoteName('#__virtuemart_countries'))
            ->set($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('virtuemart_country_id') . ' = ' . (int) $args['country'])
    )->execute();
}

// 2. Parcel locker method params (pipe-delimited key=json pairs).
$token = $args['mode'] === 'manual' ? '' : trim((string) getenv('INPOST_TOKEN'));
if ($args['mode'] === 'token' && $token === '') {
    fwrite(STDERR, "mode=token needs INPOST_TOKEN in the container environment (docker/.env)\n");
    exit(1);
}

$overrides = [
    'countries'        => $args['country'] === 'none' ? '[]' : json_encode([(string) (int) $args['country']]),
    'nbproducts_start' => '0',
    'nbproducts_stop'  => (string) (int) $args['limit'],
    'inpost_token'     => json_encode($token),
    'inpost_sandbox'   => json_encode((string) (int) $args['sandbox']),
];

$db->setQuery(
    $db->getQuery(true)
        ->select($db->quoteName(['virtuemart_shipmentmethod_id', 'shipment_params']))
        ->from($db->quoteName('#__virtuemart_shipmentmethods'))
        ->where($db->quoteName('shipment_element') . ' = ' . $db->quote('parcellocker'))
);
$row = $db->loadObject();
if (!$row) {
    fwrite(STDERR, "No parcellocker shipment method found\n");
    exit(1);
}
$pairs = [];
foreach (explode('|', (string) $row->shipment_params) as $chunk) {
    if ($chunk === '') {
        continue;
    }
    [$k, $v] = array_pad(explode('=', $chunk, 2), 2, '');
    $pairs[$k] = $v;
}
foreach ($overrides as $k => $v) {
    $pairs[$k] = $v;
}
$params = '';
foreach ($pairs as $k => $v) {
    $params .= $k . '=' . $v . '|';
}
$db->setQuery(
    $db->getQuery(true)
        ->update($db->quoteName('#__virtuemart_shipmentmethods'))
        ->set($db->quoteName('shipment_params') . ' = ' . $db->quote($params))
        ->where($db->quoteName('virtuemart_shipmentmethod_id') . ' = ' . (int) $row->virtuemart_shipmentmethod_id)
)->execute();
$methodId = (int) $row->virtuemart_shipmentmethod_id;

// 3. Joomla core "System - HTTP Headers" plugin: CSP, site client, enforce mode, nonce.
if ($args['csp'] === 'strict') {
    $scriptHosts = trim($args['cspscript']);
    $styleHosts  = trim($args['cspstyle']);
    $values = [
        'contentsecuritypolicy_values0' => ['directive' => 'script-src', 'value' => trim("'self' " . $scriptHosts), 'client' => 'site'],
        'contentsecuritypolicy_values1' => ['directive' => 'style-src', 'value' => trim("'self' " . $styleHosts), 'client' => 'site'],
        'contentsecuritypolicy_values2' => ['directive' => 'object-src', 'value' => "'none'", 'client' => 'site'],
        'contentsecuritypolicy_values3' => ['directive' => 'base-uri', 'value' => "'self'", 'client' => 'site'],
    ];
    $cspParams = [
        'contentsecuritypolicy'             => '1',
        'contentsecuritypolicy_client'      => 'site',
        'contentsecuritypolicy_report_only' => '0',
        'nonce_enabled'                     => '1',
        'script_hashes_enabled'             => '0',
        'strict_dynamic_enabled'            => '0',
        'style_hashes_enabled'              => '0',
        'frame_ancestors_self_enabled'      => '1',
        'contentsecuritypolicy_values'      => $values,
    ];
    $enabled = 1;
} else {
    $cspParams = ['contentsecuritypolicy' => '0'];
    $enabled   = 1;
}
$db->setQuery(
    $db->getQuery(true)
        ->update($db->quoteName('#__extensions'))
        ->set($db->quoteName('params') . ' = ' . $db->quote(json_encode($cspParams)))
        ->set($db->quoteName('enabled') . ' = ' . $enabled)
        ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
        ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
        ->where($db->quoteName('element') . ' = ' . $db->quote('httpheaders'))
)->execute();

// 4. Make sure the front-end sees no stale cache.
@array_map('unlink', glob(JPATH_BASE . '/cache/*/*') ?: []);

echo '[setup-shop] method=' . $methodId . ' mode=' . $args['mode'] . ' sandbox=' . $args['sandbox']
    . ' country=' . $args['country'] . ' nbproducts_stop=' . (int) $args['limit'] . ' csp=' . $args['csp']
    . " oncheckout_ajax=1\n";
