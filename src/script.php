<?php
/**
 * @package     Joomla.Plugin.VmShipment.Parcellocker
 * @copyright   (C) 2026 PlayerPL
 * @license     GNU General Public License version 2; see LICENSE
 * SPDX-License-Identifier: GPL-2.0-only
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

if (!class_exists('PlgVmshipmentParcellockerInstaller'))
{
	/**
	 * Joomla 5/6 installer script enforcing PHP 8.1.0+.
	 *
	 * @since  1.0.0
	 */
	class PlgVmshipmentParcellockerInstaller implements InstallerScriptInterface
	{
		/**
		 * Minimum supported PHP version.
		 *
		 * @var    string
		 * @since  1.0.0
		 */
		public const MIN_PHP_VERSION = '8.1.0';

		/**
		 * Runtime PHP version string (injectable for unit tests).
		 *
		 * @var    string
		 * @since  1.0.0
		 */
		private string $phpVersion;

		/**
		 * Constructor.
		 *
		 * @param   string  $phpVersion  PHP version to validate in preflight()
		 *
		 * @since   1.0.0
		 */
		public function __construct(string $phpVersion = PHP_VERSION)
		{
			$this->phpVersion = $phpVersion;
		}

		/**
		 * Called on fresh installation.
		 *
		 * @param   InstallerAdapter  $adapter  Installer adapter instance
		 *
		 * @return  boolean
		 *
		 * @since   1.0.0
		 */
		public function install(InstallerAdapter $adapter): bool
		{
			return true;
		}

		/**
		 * Called on extension update.
		 *
		 * @param   InstallerAdapter  $adapter  Installer adapter instance
		 *
		 * @return  boolean
		 *
		 * @since   1.0.0
		 */
		public function update(InstallerAdapter $adapter): bool
		{
			return true;
		}

		/**
		 * Called on extension uninstallation.
		 *
		 * @param   InstallerAdapter  $adapter  Installer adapter instance
		 *
		 * @return  boolean
		 *
		 * @since   1.0.0
		 */
		public function uninstall(InstallerAdapter $adapter): bool
		{
			return true;
		}

		/**
		 * Verify minimum PHP version before install or update.
		 *
		 * @param   string            $type     Install action type (install, update, discover_install, uninstall)
		 * @param   InstallerAdapter  $adapter  Installer adapter instance
		 *
		 * @return  boolean
		 *
		 * @since   1.0.0
		 */
		public function preflight(string $type, InstallerAdapter $adapter): bool
		{
			if (strtolower($type) === 'uninstall')
			{
				return true;
			}

			if (version_compare($this->phpVersion, self::MIN_PHP_VERSION, '<'))
			{
				try
				{
					Factory::getApplication()->enqueueMessage(
						sprintf(
							'Parcel Locker Shipping for VirtueMart (InPost) requires PHP %s or newer (current version: %s).',
							self::MIN_PHP_VERSION,
							$this->phpVersion
						),
						'error'
					);
				}
				catch (\Throwable $e)
				{
					// Ignore application lookup failures in minimal CLI contexts.
				}

				return false;
			}

			return true;
		}

		/**
		 * Called after install, update or uninstall.
		 *
		 * @param   string            $type     Install action type (install, update, discover_install, uninstall)
		 * @param   InstallerAdapter  $adapter  Installer adapter instance
		 *
		 * @return  boolean
		 *
		 * @since   1.0.0
		 */
		public function postflight(string $type, InstallerAdapter $adapter): bool
		{
			return true;
		}
	}
}

return new class implements ServiceProviderInterface
{
	/**
	 * Register the installer script service with the child DI container.
	 *
	 * @param   Container  $container  Joomla DI container
	 *
	 * @return  void
	 *
	 * @since   1.0.0
	 */
	public function register(Container $container): void
	{
		$container->set(
			InstallerScriptInterface::class,
			new PlgVmshipmentParcellockerInstaller(PHP_VERSION)
		);
	}
};
