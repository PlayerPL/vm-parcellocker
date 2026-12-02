<?php
/**
 * @package     Joomla.Plugin.VmShipment.Parcellocker
 * @copyright   (C) 2026 PlayerPL
 * @license     GNU General Public License version 2; see LICENSE
 * SPDX-License-Identifier: GPL-2.0-only
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\Database\DatabaseInterface;

if (!class_exists('vmPSPlugin'))
{
	require VMPATH_PLUGINLIBS . DIRECTORY_SEPARATOR . 'vmpsplugin.php';
}

/**
 * VirtueMart shipment plugin for InPost Paczkomat parcel lockers.
 *
 * @since  1.0.0
 */
class plgVmShipmentParcellocker extends vmPSPlugin
{
	/**
	 * Singleton instance reference used by VirtueMart plugin loader.
	 *
	 * @var    static|false
	 * @since  1.0.0
	 */
	public static $_this = false;

	private const SESSION_NAMESPACE = 'plgVmShipmentParcellocker';

	private const SESSION_KEY_CODE = self::SESSION_NAMESPACE . '.locker_code';

	private const SESSION_KEY_ADDRESS = self::SESSION_NAMESPACE . '.locker_address';

	private const SESSION_KEY_CONFIRMED_ORDER = self::SESSION_NAMESPACE . '.confirmed_order_id';

	private const MAX_LOCKER_CODE_LENGTH = 50;

	private const MAX_LOCKER_ADDRESS_LENGTH = 300;

	/**
	 * Outcomes of persistShipmentRow(): shipment row stored, only the order-history fallback saved, nothing saved.
	 */
	private const PERSIST_ROW_STORED = 'row_stored';

	private const PERSIST_HISTORY_SAVED = 'history_saved';

	private const PERSIST_NOTHING_SAVED = 'nothing_saved';

	private const GEOWIDGET_PROD_BASE_URL = 'https://geowidget.inpost.pl';

	private const GEOWIDGET_SANDBOX_BASE_URL = 'https://sandbox-easy-geowidget-sdk.easypack24.net';

	private const DEFAULT_GEOWIDGET_CONFIG = 'parcelCollect';

	private const ALLOWED_GEOWIDGET_CONFIGS = ['parcelCollect', 'parcelCollectPayment'];

	private const DEFAULT_BUTTON_STYLE = 'primary';

	private const ALLOWED_BUTTON_STYLES = ['primary', 'secondary', 'outline', 'inpost', 'link'];

	private const MAX_BUTTON_CSS_CLASS_LENGTH = 200;

	/**
	 * One separator followed by exactly three digits, e.g. "1.000" or "12,500": 1000/12500 in
	 * German or Polish notation, 1/12.5 in English. A leading zero ("0.250") cannot start a
	 * thousands group, so such values are plain decimals and are not matched.
	 */
	private const AMBIGUOUS_NUMBER_PATTERN = '/^[+-]?[1-9]\d{0,2}[.,]\d{3}$/';

	/**
	 * Guard ensuring front-end CSS and JS assets are registered once per request.
	 *
	 * @var    boolean
	 * @since  1.0.0
	 */
	private static bool $frontendAssetsLoaded = false;

	/**
	 * Guard ensuring admin configuration layout styles are registered once per request.
	 *
	 * @var    boolean
	 * @since  1.0.0
	 */
	private static bool $adminAssetsLoaded = false;

	/**
	 * Shipment method ID that failed parcel locker validation on the current checkout request.
	 *
	 * @var    integer
	 * @since  1.0.0
	 */
	private int $missingLockerMethodId = 0;

	/**
	 * Constructor.
	 *
	 * @param   object  $subject  Observable subject
	 * @param   array   $config   Plugin configuration
	 */
	public function __construct(&$subject, $config)
	{
		parent::__construct($subject, $config);

		$this->_loggable   = true;
		$this->_tablepkey  = 'id';
		$this->_tableId    = 'id';
		$this->tableFields = array_keys($this->getTableSQLFields());
		$varsToPush        = $this->getVarsToPush();
		$this->addVarsToPushCore($varsToPush, 0);
		$this->setConfigParameterable($this->_configTableFieldName, $varsToPush);
		$this->setConvertable(['orderamount_start', 'orderamount_stop', 'cost', 'package_fee', 'free_shipment']);
	}

	/**
	 * Create or update the plugin database table schema on install/save.
	 *
	 * @return  string
	 */
	public function getVmPluginCreateTableSQL()
	{
		return $this->createTableSQL('Parcel Locker Shipment Table');
	}

	/**
	 * Define columns for #__virtuemart_shipment_plg_parcellocker.
	 *
	 * @return  array<string, string>
	 */
	public function getTableSQLFields()
	{
		return [
			'id'                           => 'int(1) UNSIGNED NOT NULL AUTO_INCREMENT',
			'virtuemart_order_id'          => 'int(11) UNSIGNED',
			'order_number'                 => 'char(32)',
			'virtuemart_shipmentmethod_id' => 'mediumint(1) UNSIGNED',
			'shipment_name'                => 'varchar(5000)',
			'order_weight'                 => 'decimal(15,4)',
			'shipment_weight_unit'         => "char(3) DEFAULT 'KG'",
			'shipment_cost'                => 'decimal(10,2)',
			'shipment_package_fee'         => 'decimal(10,2)',
			'tax_id'                       => 'smallint(1)',
			'locker_code'                  => "varchar(50) NOT NULL DEFAULT ''",
			'locker_address'               => "varchar(300) NOT NULL DEFAULT ''",
		];
	}

	/**
	 * Display selected parcel locker on the front-end order details and emails.
	 *
	 * @param   integer  $virtuemartOrderId           Order ID
	 * @param   integer  $virtuemartShipmentMethodId  Shipment method ID
	 * @param   string   $shipmentName                Rendered shipment name HTML
	 *
	 * @return  null
	 */
	public function plgVmOnShowOrderFEShipment($virtuemartOrderId, $virtuemartShipmentMethodId, &$shipmentName)
	{
		$orderId  = (int) $virtuemartOrderId;
		$methodId = (int) $virtuemartShipmentMethodId;

		if ($this->selectedThisByMethodId($methodId))
		{
			$this->onShowOrderFE($virtuemartOrderId, $virtuemartShipmentMethodId, $shipmentName);
			$shipinfo     = $this->getOrderShipmentRecord($orderId);
			$shipmentName = $this->appendLockerHtml((string) $shipmentName, $shipinfo);

			return null;
		}

		// M6 fallback: when the shipment method was later unpublished or deleted,
		// selectedThisByMethodId() returns false on the front end. Check the stored row directly.
		if ($methodId <= 0 || $orderId <= 0)
		{
			return null;
		}

		$shipinfo = $this->getOrderShipmentRecord($orderId);

		if ($shipinfo === null || (int) ($shipinfo->virtuemart_shipmentmethod_id ?? 0) !== $methodId)
		{
			return null;
		}

		$baseName = (string) $shipmentName !== ''
			? (string) $shipmentName
			: (string) ($shipinfo->shipment_name ?? '');

		$shipmentName = $this->appendLockerHtml($baseName, $shipinfo);

		return null;
	}

	/**
	 * Store shipment and selected parcel locker data once an order is confirmed.
	 *
	 * @param   VirtueMartCart  $cart   Active shopping cart
	 * @param   mixed           $order  Confirmed order data array from VirtueMartModelOrders::getOrder(); without a
	 *                                  BT object in details it is handled like an unknown shipment method
	 *
	 * @return  boolean|null
	 */
	public function plgVmConfirmedOrder(VirtueMartCart $cart, $order)
	{
		$orderBt = is_array($order) ? ($order['details']['BT'] ?? null) : null;
		$orderId = is_object($orderBt) ? (int) ($orderBt->virtuemart_order_id ?? 0) : 0;
		$method  = is_object($orderBt) ? $this->getVmPluginMethod($orderBt->virtuemart_shipmentmethod_id ?? 0) : false;

		if (!$method)
		{
			$this->clearSessionLocker();

			return null;
		}

		if (!$this->selectedThisElement((string) ($method->shipment_element ?? '')))
		{
			$this->clearSessionLocker();

			return false;
		}

		/*
		 * Do not clear a "stale" locker here: VirtueMart has already put the new order ID on the
		 * cart, so a retry after a failed payment would look stale and lose a locker that passed
		 * plgVmOnCheckoutCheckDataShipment() in this same request.
		 */
		$lockerCode    = $this->getSessionLockerCode();
		$lockerAddress = $this->getSessionLockerAddress();

		if ($this->persistShipmentRow($cart, $order, $method, $lockerCode, $lockerAddress) === self::PERSIST_NOTHING_SAVED)
		{
			// Nothing was saved: leave the session locker untouched and do not mark it as confirmed.
			return true;
		}

		// Mark the locker as confirmed for this order ID; clearStaleConfirmedLocker() drops it
		// once VirtueMart empties the cart or a different order begins.
		if ($orderId > 0)
		{
			Factory::getApplication()->getSession()->set(self::SESSION_KEY_CONFIRMED_ORDER, $orderId);
		}
		else
		{
			$this->clearSessionLocker();
		}

		return true;
	}

	/**
	 * Store the parcel locker of an order created outside the customer checkout.
	 *
	 * Integration trigger for other plugins, for example a payment integration that creates the order from a
	 * server-to-server request without a customer session, so plgVmConfirmedOrder() never runs for it. The caller
	 * imports the vmshipment plugin group and dispatches this event through VirtueMart's plugin events. The
	 * session is never read or written. Repeating the call for the same order and locker code is safe.
	 *
	 * @param   VirtueMartCart  $cart           Cart the order was created from, with products and prices prepared
	 * @param   mixed           $order          Order data array as returned by VirtueMartModelOrders::getOrder();
	 *                                          anything without an object in details/BT is rejected
	 * @param   mixed           $lockerCode     InPost point code string, for example RSL218; untrusted, sanitized here,
	 *                                          non-scalar values count as empty
	 * @param   mixed           $lockerAddress  Locker address string, may be empty; untrusted, sanitized here
	 *
	 * @return  boolean|null  True when the locker is stored for the order, including an identical repeated call and
	 *                        the completion of a row with an empty locker code. False on invalid input, when the
	 *                        order already has a different locker, or when nothing could be saved. Null when the
	 *                        order does not use a shipment method of this plugin.
	 *
	 * @since   1.1.0
	 */
	public function plgVmOnStoreParcelLockerForOrder(VirtueMartCart $cart, $order, $lockerCode, $lockerAddress = '')
	{
		if (!is_array($order) || !is_object($order['details']['BT'] ?? null))
		{
			return false;
		}

		$orderBt = $order['details']['BT'];
		$orderId = (int) ($orderBt->virtuemart_order_id ?? 0);

		if ($orderId <= 0)
		{
			return false;
		}

		$methodId = (int) ($orderBt->virtuemart_shipmentmethod_id ?? 0);
		$method   = $methodId > 0 ? $this->getVmPluginMethod($methodId) : false;

		if (!$method)
		{
			return null;
		}

		if (!$this->selectedThisElement((string) ($method->shipment_element ?? '')))
		{
			return null;
		}

		$code    = is_scalar($lockerCode) ? $this->sanitizeLockerValue((string) $lockerCode, self::MAX_LOCKER_CODE_LENGTH) : '';
		$address = is_scalar($lockerAddress) ? $this->sanitizeLockerValue((string) $lockerAddress, self::MAX_LOCKER_ADDRESS_LENGTH) : '';

		if ($code === '')
		{
			return false;
		}

		$existing = $this->getOrderShipmentRecord($orderId);

		if ($existing !== null)
		{
			$existingCode = $this->sanitizeLockerValue((string) ($existing->locker_code ?? ''), self::MAX_LOCKER_CODE_LENGTH);

			if ($existingCode === $code)
			{
				return true;
			}

			if ($existingCode !== '')
			{
				$orderNumber = (string) ($orderBt->order_number ?? '');

				vmError(
					sprintf(
						'Parcel locker: order %s already has locker %s; locker %s was not stored.',
						$orderNumber !== '' ? $orderNumber : (string) $orderId,
						$existingCode,
						$code
					)
				);

				return false;
			}

			// A row without a locker, e.g. written by plgVmConfirmedOrder() for an order created in the back office.
			return $this->updateShipmentRowLocker($existing, $code, $address);
		}

		return $this->persistShipmentRow($cart, $order, $method, $code, $address) !== self::PERSIST_NOTHING_SAVED;
	}

	/**
	 * Fill in the locker of an existing shipment row in place, keeping its id and all other columns.
	 *
	 * The stored columns are passed back unchanged and the row is preloaded, so VmTable updates the row by its
	 * primary key instead of inserting a second one or resetting columns that are not part of the update.
	 *
	 * @param   \stdClass  $row            Stored shipment row
	 * @param   string     $lockerCode     Sanitized locker code
	 * @param   string     $lockerAddress  Sanitized locker address
	 *
	 * @return  boolean  True when the store reports the same row id
	 *
	 * @since   1.1.0
	 */
	private function updateShipmentRowLocker(\stdClass $row, string $lockerCode, string $lockerAddress): bool
	{
		$rowId = (int) ($row->{$this->_tablepkey} ?? 0);

		if ($rowId <= 0)
		{
			return false;
		}

		$values = [];

		foreach ($this->tableFields as $field)
		{
			if (property_exists($row, $field))
			{
				$values[$field] = $row->{$field};
			}
		}

		$values[$this->_tablepkey] = $rowId;
		$values['locker_code']     = $lockerCode;
		$values['locker_address']  = $lockerAddress;

		$stored = $this->storePSPluginInternalData($values, 0, true);

		return $this->extractStoredRecordId($stored, $values) === $rowId;
	}

	/**
	 * Build the shipment row for an order and store it, falling back to the order history when the store fails.
	 *
	 * Shared by plgVmConfirmedOrder() and plgVmOnStoreParcelLockerForOrder(). It never reads or writes the session.
	 *
	 * @param   VirtueMartCart  $cart           Cart the order was created from; cartPrices may be empty
	 * @param   array           $order          Order data with details and BT, as returned by VirtueMartModelOrders::getOrder()
	 * @param   \stdClass       $method         Resolved shipment method of this plugin
	 * @param   string          $lockerCode     Sanitized locker code
	 * @param   string          $lockerAddress  Sanitized locker address
	 *
	 * @return  string  PERSIST_ROW_STORED when the shipment row was stored, PERSIST_HISTORY_SAVED when only the
	 *                  order-history fallback was saved, PERSIST_NOTHING_SAVED when neither could be saved.
	 *
	 * @since   1.1.0
	 */
	private function persistShipmentRow(
		VirtueMartCart $cart,
		array $order,
		$method,
		string $lockerCode,
		string $lockerAddress
	): string
	{
		$orderBt = $order['details']['BT'] ?? null;

		if (!is_object($orderBt))
		{
			$orderBt = new \stdClass;
		}

		$this->convertToVendorCurrency($method);

		$cartPrices     = is_array($cart->cartPrices) ? $cart->cartPrices : [];
		$salesPrice     = (float) ($cartPrices['salesPrice'] ?? 0.0);
		$isFreeShipment = $method->free_shipment > 0.0 && $salesPrice >= $method->free_shipment;
		$weightUnit     = !empty($method->weight_unit) ? (string) $method->weight_unit : 'KG';

		$orderId     = (int) ($orderBt->virtuemart_order_id ?? 0);
		$orderNumber = (string) ($orderBt->order_number ?? '');
		$orderStatus = (string) ($orderBt->order_status ?? 'P');

		$values = [
			'virtuemart_order_id'          => $orderBt->virtuemart_order_id ?? null,
			'order_number'                 => $orderNumber,
			'virtuemart_shipmentmethod_id' => $orderBt->virtuemart_shipmentmethod_id ?? null,
			'shipment_name'                => (string) ($method->shipment_name ?? ''),
			'order_weight'                 => $this->calculateOrderWeight($cart, $weightUnit),
			'shipment_weight_unit'         => $weightUnit,
			'shipment_cost'                => $isFreeShipment ? 0.0 : $this->normalizeFloat($method->cost ?? 0),
			'shipment_package_fee'         => $isFreeShipment ? 0.0 : $this->normalizeFloat($method->package_fee ?? 0),
			'tax_id'                       => $method->tax_id ?? 0,
			'locker_code'                  => $lockerCode,
			'locker_address'               => $lockerAddress,
		];

		$stored   = $this->storePSPluginInternalData($values);
		$storedId = $this->extractStoredRecordId($stored, $values);

		if ($storedId > 0)
		{
			return self::PERSIST_ROW_STORED;
		}

		// The order already exists, so keep the locker visible to the admin in the order history and log the failure.
		$historySaved = $this->saveLockerToOrderHistory($orderId, $orderStatus, $lockerCode, $lockerAddress);

		vmError(
			sprintf(
				'Parcel locker: failed to store shipment data for order %s (locker: %s).',
				$orderNumber !== '' ? $orderNumber : (string) $orderId,
				$lockerCode
			)
		);

		return $historySaved ? self::PERSIST_HISTORY_SAVED : self::PERSIST_NOTHING_SAVED;
	}

	/**
	 * Extract the primary key value returned or populated by storePSPluginInternalData().
	 *
	 * @param   mixed                 $stored  Return value of storePSPluginInternalData()
	 * @param   array<string, mixed>  $values  Values array passed to storePSPluginInternalData()
	 *
	 * @return  integer
	 */
	private function extractStoredRecordId(mixed $stored, array $values): int
	{
		if (is_array($stored))
		{
			return (int) ($stored[$this->_tablepkey] ?? 0);
		}

		if (is_int($stored))
		{
			return $stored;
		}

		if ($stored !== false && isset($values[$this->_tablepkey]))
		{
			return (int) $values[$this->_tablepkey];
		}

		return 0;
	}

	/**
	 * Record selected locker details in #__virtuemart_order_histories when the shipment table insert fails.
	 *
	 * @param   integer  $orderId      VirtueMart order ID
	 * @param   string   $orderStatus  Current order status code
	 * @param   string   $lockerCode   Sanitized locker code
	 * @param   string   $lockerAddr   Sanitized locker address
	 *
	 * @return  boolean
	 */
	private function saveLockerToOrderHistory(int $orderId, string $orderStatus, string $lockerCode, string $lockerAddr): bool
	{
		if ($orderId <= 0 || $lockerCode === '')
		{
			return false;
		}

		$details = $lockerCode . ($lockerAddr !== '' ? ', ' . $lockerAddr : '');
		$comment = vmText::_('VMSHIPMENT_PARCELLOCKER_CLIENT_LOCKER') . ': ' . $details;
		$status  = $orderStatus !== '' ? $orderStatus : 'P';

		try
		{
			$db  = Factory::getContainer()->get(DatabaseInterface::class);
			$sql = 'INSERT INTO ' . $db->quoteName('#__virtuemart_order_histories')
				. ' ('
				. $db->quoteName('virtuemart_order_id') . ', '
				. $db->quoteName('order_status_code') . ', '
				. $db->quoteName('customer_notified') . ', '
				. $db->quoteName('comments') . ', '
				. $db->quoteName('created_on')
				. ') VALUES ('
				. $orderId . ', '
				. $db->quote($status) . ', '
				. '0, '
				. $db->quote($comment) . ', '
				. $db->quote(gmdate('Y-m-d H:i:s'))
				. ')';
			$db->setQuery($sql)->execute();

			return true;
		}
		catch (\Throwable $e)
		{
			return false;
		}
	}

	/**
	 * Display shipment details in the VirtueMart back-end order view.
	 *
	 * @param   integer  $virtuemartOrderId           Order ID
	 * @param   integer  $virtuemartShipmentMethodId  Shipment method ID
	 *
	 * @return  string|null
	 */
	public function plgVmOnShowOrderBEShipment($virtuemartOrderId, $virtuemartShipmentMethodId)
	{
		if (!$this->selectedThisByMethodId($virtuemartShipmentMethodId))
		{
			$orderId  = (int) $virtuemartOrderId;
			$methodId = (int) $virtuemartShipmentMethodId;
			$shipinfo = ($orderId > 0 && $methodId > 0) ? $this->getOrderShipmentRecord($orderId) : null;

			if ($shipinfo === null || (int) ($shipinfo->virtuemart_shipmentmethod_id ?? 0) !== $methodId)
			{
				return null;
			}
		}

		return $this->getOrderShipmentHtml($virtuemartOrderId);
	}

	/**
	 * Render back-end HTML table for the order's shipment record.
	 *
	 * @param   integer  $virtuemartOrderId  Order ID
	 *
	 * @return  string
	 */
	protected function getOrderShipmentHtml($virtuemartOrderId)
	{
		$shipinfo = $this->getOrderShipmentRecord((int) $virtuemartOrderId);

		if ($shipinfo === null)
		{
			return vmText::sprintf('VMSHIPMENT_PARCELLOCKER_NO_ENTRY_FOUND', (int) $virtuemartOrderId);
		}

		if (!class_exists('CurrencyDisplay'))
		{
			require JPATH_VM_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'currencydisplay.php';
		}

		$currency = CurrencyDisplay::getInstance();
		$taxId    = (int) ($shipinfo->tax_id ?? 0);

		if ($taxId === -1)
		{
			$taxDisplay = vmText::_('COM_VIRTUEMART_PRODUCT_TAX_NONE');
		}
		elseif ($taxId === 0)
		{
			$taxDisplay = vmText::_('COM_VIRTUEMART_PRODUCT_TAX_NO_SPECIAL');
		}
		else
		{
			$tax        = ShopFunctions::getTaxByID($taxId);
			$taxDisplay = (is_array($tax) && isset($tax['calc_value'], $tax['calc_value_mathop']))
				? $tax['calc_value'] . ' ' . $tax['calc_value_mathop']
				: (string) $taxId;
		}

		$lockerCode    = $this->sanitizeLockerValue((string) ($shipinfo->locker_code ?? ''), self::MAX_LOCKER_CODE_LENGTH);
		$lockerAddress = $this->sanitizeLockerValue((string) ($shipinfo->locker_address ?? ''), self::MAX_LOCKER_ADDRESS_LENGTH);

		$html  = '<table class="adminlist table">' . "\n";
		$html .= $this->getHtmlHeaderBE();
		$html .= $this->getHtmlRowBE('COM_VIRTUEMART_SHIPMENT_NAME', (string) ($shipinfo->shipment_name ?? ''));
		$html .= $this->getHtmlRowBE(
			'VMSHIPMENT_PARCELLOCKER_ORDER_WEIGHT',
			$shipinfo->order_weight . ' ' . ShopFunctions::renderWeightUnit($shipinfo->shipment_weight_unit)
		);
		$html .= $this->getHtmlRowBE('VMSHIPMENT_PARCELLOCKER_COST', $currency->priceDisplay($shipinfo->shipment_cost));
		$html .= $this->getHtmlRowBE('VMSHIPMENT_PARCELLOCKER_PACKAGE_FEE', $currency->priceDisplay($shipinfo->shipment_package_fee));
		$html .= $this->getHtmlRowBE('VMSHIPMENT_PARCELLOCKER_TAX', $taxDisplay);
		$html .= '<tr><td class="key">' . $this->escapeHtml(vmText::_('VMSHIPMENT_PARCELLOCKER_CLIENT_LOCKER_CODE'))
			. '</td><td>' . $this->escapeHtml($lockerCode) . '</td></tr>';
		$html .= '<tr><td class="key">' . $this->escapeHtml(vmText::_('VMSHIPMENT_PARCELLOCKER_CLIENT_LOCKER_ADDRESS'))
			. '</td><td>' . $this->escapeHtml($lockerAddress) . '</td></tr>';
		$html .= '</table>' . "\n";

		return $html;
	}

	/**
	 * Calculate shipping cost for the given cart and method.
	 *
	 * @param   VirtueMartCart  $cart        Active shopping cart
	 * @param   \stdClass       $method      Shipment method parameters
	 * @param   array           $cartPrices  Calculated cart prices
	 *
	 * @return  float
	 */
	public function getCosts(VirtueMartCart $cart, $method, $cartPrices)
	{
		$this->convertToVendorCurrency($method);

		$freeShipment = $this->normalizeFloat($method->free_shipment ?? 0);
		$salesPrice   = (float) ($cartPrices['salesPrice'] ?? 0.0);

		if ($freeShipment > 0.0 && $salesPrice >= $freeShipment)
		{
			return 0.0;
		}

		return $this->normalizeFloat($method->cost ?? 0) + $this->normalizeFloat($method->package_fee ?? 0);
	}

	/**
	 * Verify whether the shipment method matches cart restrictions and sync POST locker data.
	 *
	 * @param   VirtueMartCart  $cart        Active shopping cart
	 * @param   \stdClass       $method      Shipment method parameters
	 * @param   array           $cartPrices  Calculated cart prices
	 *
	 * @return  boolean
	 */
	protected function checkConditions($cart, $method, $cartPrices)
	{
		$this->clearStaleConfirmedLocker($cart);

		$methodId       = (int) ($method->virtuemart_shipmentmethod_id ?? 0);
		$postedMethodId = Factory::getApplication()->getInput()->post->getInt('virtuemart_shipmentmethod_id', 0);
		$cartMethodId   = (int) ($cart->virtuemart_shipmentmethod_id ?? 0);

		if ($methodId > 0 && ($postedMethodId === $methodId || ($postedMethodId === 0 && $cartMethodId === $methodId)))
		{
			$this->saveLockerFromPost($methodId);
		}

		$this->convertToVendorCurrency($method);

		$weightUnit  = !empty($method->weight_unit) ? (string) $method->weight_unit : 'KG';
		$orderWeight = $this->calculateOrderWeight($cart, $weightUnit);
		$address     = $cart->getST();

		$countryId = is_array($address) ? (int) ($address['virtuemart_country_id'] ?? 0) : 0;
		$countries = $this->normalizeIntList($method->countries ?? []);

		if ($countries !== [] && !in_array($countryId, $countries, true))
		{
			vmdebug('checkConditions ' . ($method->shipment_name ?? '') . ' country does not fit');

			return false;
		}

		$weightCond      = $this->checkWeightCondition($orderWeight, $method);
		$nbProductsCond  = $this->checkProductCountCondition($cart, $method);
		$orderAmountCond = $this->checkOrderAmountCondition($cartPrices, $method);
		$categoryCond    = $this->checkCategoryCondition($cart, $method);

		$allConditions = (int) $weightCond + (int) $nbProductsCond + (int) $orderAmountCond + (int) $categoryCond;

		if ($allConditions === 4)
		{
			return true;
		}

		vmdebug('checkConditions ' . ($method->shipment_name ?? '') . ' does not fit');

		return false;
	}

	/**
	 * Normalize numeric configuration parameters on the shipment method object.
	 *
	 * @param   \stdClass  $method  Shipment method object
	 *
	 * @return  void
	 */
	public function convert(&$method)
	{
		$method->weight_start      = $this->normalizeFloat($method->weight_start ?? 0);
		$method->weight_stop       = $this->normalizeFloat($method->weight_stop ?? 0);
		$method->orderamount_start = $this->normalizeFloat($method->orderamount_start ?? 0);
		$method->orderamount_stop  = $this->normalizeFloat($method->orderamount_stop ?? 0);
		$method->nbproducts_start  = (int) ($method->nbproducts_start ?? 0);
		$method->nbproducts_stop   = (int) ($method->nbproducts_stop ?? 0);
		$method->cost              = $this->normalizeFloat($method->cost ?? 0);
		$method->package_fee       = $this->normalizeFloat($method->package_fee ?? 0);
		$method->free_shipment     = $this->normalizeFloat($method->free_shipment ?? 0);
	}

	/**
	 * Normalize localized numeric fields before delegating currency conversion to VirtueMart.
	 *
	 * @param   \stdClass  $method  Shipment method object
	 *
	 * @return  void
	 */
	public function convertToVendorCurrency(&$method)
	{
		$this->convert($method);

		parent::convertToVendorCurrency($method);
	}

	/**
	 * Check whether the cart weight satisfies method bounds.
	 *
	 * @param   float      $orderWeight  Total cart weight
	 * @param   \stdClass  $method       Shipment method object
	 *
	 * @return  boolean
	 */
	private function checkWeightCondition($orderWeight, $method)
	{
		return ($orderWeight >= $method->weight_start && $orderWeight <= $method->weight_stop)
			|| ($method->weight_start <= $orderWeight && $method->weight_stop === 0.0)
			|| ($method->weight_start == 0 && $method->weight_stop == 0);
	}

	/**
	 * Check whether the total item quantity satisfies method bounds.
	 *
	 * @param   VirtueMartCart  $cart    Active shopping cart
	 * @param   \stdClass       $method  Shipment method object
	 *
	 * @return  boolean
	 */
	private function checkProductCountCondition($cart, $method)
	{
		if (empty($method->nbproducts_start) && empty($method->nbproducts_stop))
		{
			return true;
		}

		$nbProducts = 0;

		if (!empty($cart->products) && is_iterable($cart->products))
		{
			foreach ($cart->products as $product)
			{
				$nbProducts += (int) ($product->quantity ?? 0);
			}
		}

		if ($nbProducts <= 0)
		{
			return false;
		}

		return ($nbProducts >= $method->nbproducts_start && $nbProducts <= $method->nbproducts_stop)
			|| ($method->nbproducts_start <= $nbProducts && $method->nbproducts_stop == 0);
	}

	/**
	 * Check whether the cart sales price satisfies method bounds.
	 *
	 * @param   array      $cartPrices  Calculated cart prices
	 * @param   \stdClass  $method      Shipment method object
	 *
	 * @return  boolean
	 */
	private function checkOrderAmountCondition($cartPrices, $method)
	{
		if (empty($method->orderamount_start) && empty($method->orderamount_stop))
		{
			return true;
		}

		$amount = (float) ($cartPrices['salesPrice'] ?? 0.0);

		return ($amount >= $method->orderamount_start && $amount <= $method->orderamount_stop)
			|| ($method->orderamount_start <= $amount && $method->orderamount_stop == 0);
	}

	/**
	 * Check allowed and blocking product categories for the shipment method.
	 *
	 * @param   VirtueMartCart  $cart    Active shopping cart
	 * @param   \stdClass       $method  Shipment method object
	 *
	 * @return  boolean
	 */
	private function checkCategoryCondition($cart, $method)
	{
		$categories = $this->normalizeIntList($method->categories ?? []);
		$blocking   = $this->normalizeIntList($method->blocking_categories ?? []);

		if ($categories === [] && $blocking === [])
		{
			return true;
		}

		if (empty($cart->products) || !is_iterable($cart->products))
		{
			return $categories === [];
		}

		$catCond = $categories === [];

		foreach ($cart->products as $product)
		{
			$productCategories = (isset($product->categories) && is_array($product->categories))
				? $this->normalizeIntList($product->categories)
				: [];

			if ($categories !== [] && array_intersect($productCategories, $categories))
			{
				$catCond = true;
			}

			if ($blocking !== [] && array_intersect($productCategories, $blocking))
			{
				return false;
			}
		}

		return $catCond;
	}

	/**
	 * Render the shipment radio option together with the parcel locker selector widget.
	 *
	 * @param   \stdClass  $plugin            Shipment method row
	 * @param   integer    $selectedPlugin    Currently selected shipment method ID
	 * @param   float      $pluginSalesPrice  Computed shipment price
	 *
	 * @return  string
	 */
	public function getPluginHtml($plugin, $selectedPlugin, $pluginSalesPrice)
	{
		$pluginMethodId = $this->_idName;
		$pluginName     = $this->_psType . '_name';
		$checked        = ($selectedPlugin == $plugin->$pluginMethodId) ? 'checked="checked"' : '';

		if (!class_exists('CurrencyDisplay'))
		{
			require JPATH_VM_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'currencydisplay.php';
		}

		$currency    = CurrencyDisplay::getInstance();
		$costDisplay = '';

		if ($pluginSalesPrice)
		{
			$priceText = $currency->priceDisplay($pluginSalesPrice);
			$costLabel = vmText::_('COM_VIRTUEMART_PLUGIN_COST_DISPLAY');

			if (str_contains($costLabel, '/'))
			{
				[$discountLabel, $feeLabel] = explode('/', $costLabel, 2);

				if ($pluginSalesPrice >= 0)
				{
					$costDisplay = '<span class="' . $this->_type . '_cost fee"> ('
						. trim($feeLabel) . ' ' . $priceText . ')</span>';
				}
				else
				{
					$costDisplay = '<span class="' . $this->_type . '_cost discount"> ('
						. trim($discountLabel) . ' ' . $priceText . ')</span>';
				}
			}
			else
			{
				$costDisplay = '<span class="' . $this->_type . '_cost fee"> ('
					. $costLabel . ' ' . $priceText . ')</span>';
			}
		}

		$selectedMachine = $this->getSessionLockerCode();
		$methodId        = (int) $plugin->$pluginMethodId;
		$token           = trim((string) ($plugin->inpost_token ?? ''));
		$sandbox         = !empty($plugin->inpost_sandbox);
		$buttonStyle     = (string) ($plugin->button_style ?? self::DEFAULT_BUTTON_STYLE);
		$buttonCssClass  = (string) ($plugin->button_css_class ?? '');
		$geowidgetConfig = $this->normalizeGeowidgetConfig((string) ($plugin->inpost_config ?? self::DEFAULT_GEOWIDGET_CONFIG));

		$this->registerFrontendAssets();
		$this->registerCartBootstrapScript();

		$widgetHtml = $this->buildGeowidgetHtml(
			$methodId,
			$token,
			$selectedMachine,
			$sandbox,
			$buttonStyle,
			$buttonCssClass,
			$geowidgetConfig
		);
		$errorHtml = '';

		if ($this->missingLockerMethodId === $methodId && $selectedMachine === '')
		{
			$errorHtml = '<div class="alert alert-warning parcellocker-error" role="alert">'
				. $this->escapeVmBs5Attr(vmText::_('VMSHIPMENT_PARCELLOCKER_ERROR_NO_LOCKER'))
				. '</div>';
		}

		return '<input type="radio" data-dynamic-update="1" name="' . $pluginMethodId . '"'
			. ' id="' . $this->_psType . '_id_' . $methodId . '"'
			. ' value="' . $methodId . '" ' . $checked . ">\n"
			. '<label for="' . $this->_psType . '_id_' . $methodId . '">'
			. '<span class="' . $this->_type . '">' . $plugin->$pluginName . $costDisplay . '</span>'
			. '</label>' . $errorHtml . $widgetHtml . "\n";
	}

	/**
	 * Register front-end external CSS and JS assets once per request via WebAssetManager.
	 *
	 * @return  void
	 */
	private function registerFrontendAssets(): void
	{
		if (self::$frontendAssetsLoaded)
		{
			return;
		}

		$doc = Factory::getApplication()->getDocument();

		if (!$doc instanceof HtmlDocument)
		{
			return;
		}

		$wa = $doc->getWebAssetManager();
		$wa->registerAndUseStyle(
			'plg_vmshipment_parcellocker.frontend',
			'plg_vmshipment_parcellocker/parcellocker.css',
			['version' => 'auto', 'relative' => true]
		);
		$wa->registerAndUseScript(
			'plg_vmshipment_parcellocker.frontend',
			'plg_vmshipment_parcellocker/parcellocker.js',
			['version' => 'auto', 'relative' => true],
			['defer' => true]
		);

		self::$frontendAssetsLoaded = true;
	}

	/**
	 * Register an idempotent #cart-js bootstrap via vmJsApi for AJAX cart responses.
	 *
	 * vmJsApi prints it as an inline script without a CSP nonce, so it is emitted only for partial
	 * responses that get swapped into an existing page. A full page load already has parcellocker.js
	 * from registerFrontendAssets(), so strict-CSP shops see no violation on normal page loads.
	 *
	 * @return  void
	 */
	private function registerCartBootstrapScript(): void
	{
		if (!class_exists('vmJsApi') || !$this->isPartialCartResponse())
		{
			return;
		}

		$cssPath = HTMLHelper::_(
			'stylesheet',
			'plg_vmshipment_parcellocker/parcellocker.css',
			['relative' => true, 'pathOnly' => true, 'version' => 'auto']
		);
		$jsPath = HTMLHelper::_(
			'script',
			'plg_vmshipment_parcellocker/parcellocker.js',
			['relative' => true, 'pathOnly' => true, 'version' => 'auto']
		);

		$cssUrl = is_string($cssPath) && $cssPath !== ''
			? $cssPath
			: '/media/plg_vmshipment_parcellocker/css/parcellocker.css';
		$jsUrl = is_string($jsPath) && $jsPath !== ''
			? $jsPath
			: '/media/plg_vmshipment_parcellocker/js/parcellocker.js';

		$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
		$cssJson   = json_encode($cssUrl, $jsonFlags) ?: '""';
		$jsJson    = json_encode($jsUrl, $jsonFlags) ?: '""';

		$bootstrapJs = <<<JS
(function() {
	if (window.ParcelLockerWidget && typeof window.ParcelLockerWidget.sync === 'function') {
		window.ParcelLockerWidget.sync();
		return;
	}
	var cssHref = {$cssJson};
	var jsSrc = {$jsJson};
	if (cssHref && !document.querySelector('link[href*="parcellocker.css"]')) {
		var l = document.createElement('link');
		l.rel = 'stylesheet';
		l.href = cssHref;
		document.head.appendChild(l);
	}
	if (jsSrc && !document.querySelector('script[src*="parcellocker.js"]')) {
		var s = document.createElement('script');
		s.src = jsSrc;
		s.defer = true;
		document.head.appendChild(s);
	}
})();
JS;

		vmJsApi::addJScript('parcellocker-cart', $bootstrapJs);
	}

	/**
	 * Whether this request renders cart HTML that the browser swaps into an already loaded page:
	 * VirtueMart's AJAX cart update (dynupdate.js requests tmpl=component) or another jQuery AJAX call.
	 *
	 * @return  boolean
	 */
	private function isPartialCartResponse(): bool
	{
		$input = Factory::getApplication()->getInput();

		if ($input->getCmd('tmpl', '') === 'component')
		{
			return true;
		}

		return strtolower($input->server->getString('HTTP_X_REQUESTED_WITH', '')) === 'xmlhttprequest';
	}

	/**
	 * Build GeoWidget map markup or manual fallback text input when no token is configured.
	 *
	 * @param   integer  $methodId         Shipment method ID
	 * @param   string   $token            InPost GeoWidget API token
	 * @param   string   $selectedMachine  Currently selected locker code
	 * @param   boolean  $sandbox          Whether to load the InPost Sandbox GeoWidget SDK
	 * @param   string   $buttonStyle      Button preset ('primary', 'secondary', 'outline', 'inpost', 'link')
	 * @param   string   $buttonCssClass   Optional custom CSS classes overriding the preset
	 * @param   string   $geowidgetConfig  InPost GeoWidget configuration mode ('parcelCollect' or 'parcelCollectPayment')
	 *
	 * @return  string
	 */
	private function buildGeowidgetHtml(
		int $methodId,
		string $token,
		string $selectedMachine,
		bool $sandbox = false,
		string $buttonStyle = self::DEFAULT_BUTTON_STYLE,
		string $buttonCssClass = '',
		string $geowidgetConfig = self::DEFAULT_GEOWIDGET_CONFIG
	): string
	{
		$lockerPrefixEsc = $this->escapeVmBs5Attr(vmText::_('VMSHIPMENT_PARCELLOCKER_CLIENT_LOCKER'));
		$selectLockerEsc = $this->escapeVmBs5Attr(vmText::_('VMSHIPMENT_PARCELLOCKER_CLIENT_SELECT_LOCKER'));

		if ($token !== '')
		{
			$baseUrl     = $sandbox ? self::GEOWIDGET_SANDBOX_BASE_URL : self::GEOWIDGET_PROD_BASE_URL;
			$openLabel   = vmText::_('VMSHIPMENT_PARCELLOCKER_OPEN_MAP');
			$closeLabel  = vmText::_('VMSHIPMENT_PARCELLOCKER_CLOSE_MAP');
			$noSelected  = vmText::_('VMSHIPMENT_PARCELLOCKER_NO_SELECTED');
			$selectedAddr = $this->getSessionLockerAddress();

			$selectedEsc = $this->escapeVmBs5Attr($selectedMachine);
			$addrEsc     = $this->escapeVmBs5Attr($selectedAddr);
			$openEsc     = $this->escapeVmBs5Attr($openLabel);
			$closeEsc    = $this->escapeVmBs5Attr($closeLabel);
			$noSelectEsc = $this->escapeVmBs5Attr($noSelected);
			$sdkBaseEsc  = $this->escapeVmBs5Attr($baseUrl);
			$tokenEsc    = $this->escapeVmBs5Attr($token);
			$widgetLang  = $this->escapeVmBs5Attr($this->getGeowidgetLanguage());
			$configEsc   = $this->escapeVmBs5Attr($this->normalizeGeowidgetConfig($geowidgetConfig));
			$btnClasses  = $this->resolveButtonClasses($buttonStyle, $buttonCssClass);
			$openClass   = $this->escapeVmBs5Attr($btnClasses['open']);
			$closeClass  = $this->escapeVmBs5Attr($btnClasses['close']);
			$labelText   = $selectedMachine !== ''
				? $selectedEsc . ($selectedAddr !== '' ? ', ' . $addrEsc : '')
				: $noSelectEsc;

			return '
<div class="parcellocker-widget-wrapper"
     data-method-id="' . $methodId . '"
     data-locker-prefix="' . $lockerPrefixEsc . '"
     data-no-selected="' . $noSelectEsc . '">
    <div class="parcellocker-controls">
        <label for="parcellocker_code_' . $methodId . '">' . $selectLockerEsc . '</label>
        <input type="text"
               id="parcellocker_code_' . $methodId . '"
               name="parcellocker_' . $methodId . '"
               value="' . $selectedEsc . '"
               readonly
               placeholder="' . $noSelectEsc . '">
        <button type="button"
                id="parcellocker_btn_' . $methodId . '"
                data-parcellocker-action="toggle"
                data-method-id="' . $methodId . '"
                data-open-text="' . $openEsc . '"
                data-close-text="' . $closeEsc . '"
                aria-expanded="false"
                aria-controls="parcellocker_map_' . $methodId . '"
                class="' . $openClass . '">' . $openEsc . '</button>
    </div>
    <input type="hidden"
           id="parcellocker_addr_' . $methodId . '"
           name="parcellocker_addr_' . $methodId . '"
           value="' . $addrEsc . '">
    <p id="parcellocker_info_' . $methodId . '"
       class="parcellocker_title parcellocker-info">' . $labelText . '</p>
    <div id="parcellocker_map_' . $methodId . '"
         class="parcellocker-map-container"
         data-method-id="' . $methodId . '"
         data-sdk-base="' . $sdkBaseEsc . '"
         data-token="' . $tokenEsc . '"
         data-language="' . $widgetLang . '"
         data-config="' . $configEsc . '"
         hidden>
        <button type="button"
                data-parcellocker-action="close"
                data-method-id="' . $methodId . '"
                aria-controls="parcellocker_map_' . $methodId . '"
                class="' . $closeClass . '">
            ✕ ' . $closeEsc . '
        </button>
    </div>
</div>';
		}

		// Fallback: plain text input when no GeoWidget token is configured
		$selectedEsc    = $this->escapeVmBs5Attr($selectedMachine);
		$placeholderEsc = $this->escapeVmBs5Attr(vmText::_('VMSHIPMENT_PARCELLOCKER_MANUAL_PLACEHOLDER'));

		return '
<div class="parcellocker-widget-wrapper"
     data-method-id="' . $methodId . '"
     data-locker-prefix="' . $lockerPrefixEsc . '">
    <label for="parcellocker_' . $methodId . '"><b>' . $selectLockerEsc . '</b></label>
    <input type="text"
        id="parcellocker_' . $methodId . '"
        name="parcellocker_' . $methodId . '"
        value="' . $selectedEsc . '"
        maxlength="' . self::MAX_LOCKER_CODE_LENGTH . '"
        placeholder="' . $placeholderEsc . '"
        autocomplete="off"
        spellcheck="false"
        data-parcellocker-manual="1"
        data-method-id="' . $methodId . '">
</div>';
	}

	/**
	 * Render the plugin name and active locker badge in the VirtueMart cart view.
	 *
	 * @param   \stdClass  $plugin  Shipment method object
	 *
	 * @return  string
	 */
	public function renderPluginName($plugin)
	{
		$pluginNameKey  = $this->_psType . '_name';
		$pluginDescKey  = $this->_psType . '_desc';
		$logosFieldName = $this->_psType . '_logos';

		$return = '';

		if (!empty($plugin->$logosFieldName))
		{
			$return = $this->displayLogos($plugin->$logosFieldName) . ' ';
		}

		$description = '';

		if (!empty($plugin->$pluginDescKey))
		{
			$description = '<span class="' . $this->_type . '_description">' . $plugin->$pluginDescKey . '</span>';
		}

		$pluginName = $return . '<span class="' . $this->_type . '_name">' . $plugin->$pluginNameKey . '</span>' . $description;

		$app        = Factory::getApplication();
		$lockerCode = $this->getSessionLockerCode();
		$view       = $app->getInput()->getString('view', '');

		if ($lockerCode !== '' && $view === 'cart')
		{
			$pluginName .= ' <b class="parcellocker_title" data-parcellocker-badge="1">'
				. $this->escapeHtml(vmText::_('VMSHIPMENT_PARCELLOCKER_CLIENT_LOCKER'))
				. ' ' . $this->escapeHtml($lockerCode) . '</b>';
		}

		return $pluginName;
	}

	/**
	 * Persist selected parcel locker from POST when the customer selects a shipment method.
	 *
	 * @param   VirtueMartCart  $cart  Active shopping cart
	 *
	 * @return  boolean|null
	 */
	public function plgVmOnSelectCheckShipment(VirtueMartCart &$cart)
	{
		$id       = $this->_idName;
		$methodId = (int) ($cart->$id ?? 0);

		if ($methodId > 0)
		{
			$this->saveLockerFromPost($methodId);
		}

		return $this->OnSelectCheck($cart);
	}

	/**
	 * Render available shipment methods on the cart page.
	 *
	 * @param   VirtueMartCart  $cart      Active shopping cart
	 * @param   integer         $selected  Currently selected shipment method ID
	 * @param   array           $htmlIn    Rendered HTML buckets per plugin
	 *
	 * @return  boolean
	 */
	public function plgVmDisplayListFEShipment(VirtueMartCart $cart, $selected = 0, &$htmlIn = [])
	{
		$this->clearStaleConfirmedLocker($cart);
		$this->registerFrontendAssets();

		return $this->displayListFE($cart, $selected, $htmlIn);
	}

	/**
	 * Calculate shipping price for the selected method and keep the locker selector visible.
	 *
	 * @param   VirtueMartCart  $cart            Active shopping cart
	 * @param   array           $cartPrices      Calculated cart prices
	 * @param   string          $cartPricesName  Rendered method title
	 *
	 * @return  boolean|null
	 */
	public function plgVmOnSelectedCalculatePriceShipment(VirtueMartCart $cart, array &$cartPrices, &$cartPricesName)
	{
		$result = $this->onSelectedCalculatePrice($cart, $cartPrices, $cartPricesName);

		if ($result === true)
		{
			$cart->automaticSelectedShipment = false;
		}

		return $result;
	}

	/**
	 * Return eligible shipment method IDs for VirtueMart's legacy automatic selection check.
	 *
	 * @param   VirtueMartCart  $cart         Active shopping cart
	 * @param   array           $cartPrices   Calculated cart prices
	 * @param   integer         $shipCounter  Eligible shipment method counter
	 *
	 * @return  array<int, int>|null
	 */
	public function plgVmOnCheckAutomaticSelectedShipment(VirtueMartCart $cart, array $cartPrices = [], &$shipCounter = 0)
	{
		return $this->onCheckAutomaticSelected($cart, $cartPrices, $shipCounter);
	}

	/**
	 * Return eligible shipment method IDs for VirtueMart 4's automatic selection check.
	 *
	 * @param   VirtueMartCart  $cart         Active shopping cart
	 * @param   array           $cartPrices   Calculated cart prices
	 * @param   integer         $shipCounter  Eligible shipment method counter
	 * @param   string          $type         Plugin type being checked
	 *
	 * @return  array<int, int>|null
	 */
	public function plgVmOnCheckAutomaticSelected(VirtueMartCart $cart, array $cartPrices, &$shipCounter, $type)
	{
		if ($type !== $this->_psType)
		{
			return null;
		}

		return $this->onCheckAutomaticSelected($cart, $cartPrices, $shipCounter);
	}

	/**
	 * Validate shipment conditions and require a chosen parcel locker before checkout.
	 *
	 * @param   VirtueMartCart  $cart  Active shopping cart
	 *
	 * @return  boolean|null
	 */
	public function plgVmOnCheckoutCheckDataShipment(VirtueMartCart $cart)
	{
		$this->clearStaleConfirmedLocker($cart);

		if (empty($cart->virtuemart_shipmentmethod_id))
		{
			return null;
		}

		$method = $this->getVmPluginMethod($cart->virtuemart_shipmentmethod_id);

		if (!$method || !$this->selectedThisElement((string) ($method->shipment_element ?? '')))
		{
			return null;
		}

		$this->_currentMethod = $method;
		$cartPrices           = is_array($cart->cartPrices) ? $cart->cartPrices : [];

		if (!$this->checkConditions($cart, $method, $cartPrices))
		{
			return false;
		}

		// Server-side check: the locker is chosen in JavaScript only, so a
		// cart can reach checkout without one. Keep the customer on the cart.
		$app        = Factory::getApplication();
		$lockerCode = $this->getSessionLockerCode();

		if ($lockerCode === '')
		{
			// VirtueMart runs this check on every cart display; warn only when
			// the customer actually presses the order button (checkout/confirm).
			$input = $app->getInput();

			if ($input->exists('checkout')
				|| $input->exists('confirm')
				|| in_array($input->getCmd('task'), ['checkout', 'confirm'], true)
			)
			{
				$this->missingLockerMethodId = (int) $cart->virtuemart_shipmentmethod_id;
				vmWarn('VMSHIPMENT_PARCELLOCKER_ERROR_NO_LOCKER');

				if ($input->getCmd('tmpl', '') === 'component')
				{
					// VirtueMart AJAX cart replacement expects #cart-view; a 303 to edit_shipment drops it
					// and leaves bs3-default.php's vm-preloader overlay stuck.
					$cart->_redirect_disabled = true;
				}
			}

			return false;
		}

		$this->missingLockerMethodId = 0;

		return true;
	}

	/**
	 * Create or update the plugin database table when storing a shipment method.
	 *
	 * @param   integer  $jpluginId  Joomla extension plugin ID
	 *
	 * @return  mixed
	 */
	public function plgVmOnStoreInstallShipmentPluginTable($jpluginId)
	{
		return $this->onStoreInstallPluginTable($jpluginId);
	}

	/**
	 * Declare plugin parameter fields for VirtueMart shipment configuration.
	 *
	 * @param   array  $data  Plugin parameter data
	 *
	 * @return  boolean
	 */
	public function plgVmDeclarePluginParamsShipmentVM3(&$data)
	{
		$this->registerAdminConfigStyles();

		return $this->declarePluginParams('shipment', $data);
	}

	/**
	 * Register scoped CSS for the VirtueMart shipment configuration tab so Chosen/Choices multi-selects are not truncated.
	 *
	 * @return  void
	 */
	private function registerAdminConfigStyles(): void
	{
		if (self::$adminAssetsLoaded)
		{
			return;
		}

		$app = Factory::getApplication();

		if (!$app->isClient('administrator'))
		{
			return;
		}

		$input = $app->getInput();

		if ($input->getCmd('option', '') !== 'com_virtuemart' || $input->getCmd('view', '') !== 'shipmentmethod')
		{
			return;
		}

		$doc = $app->getDocument();

		if (!$doc instanceof HtmlDocument)
		{
			return;
		}

		$doc->getWebAssetManager()->registerAndUseStyle(
			'plg_vmshipment_parcellocker.admin',
			'plg_vmshipment_parcellocker/parcellocker-admin.css',
			['version' => 'auto', 'relative' => true]
		);
		self::$adminAssetsLoaded = true;
	}

	/**
	 * Normalize numeric configuration fields before saving a shipment method in the back-end.
	 *
	 * @param   array      $data   Submitted shipment method data
	 * @param   \stdClass  $table  VirtueMart shipment method table
	 *
	 * @return  boolean
	 */
	public function plgVmSetOnTablePluginShipment(&$data, &$table)
	{
		$name = $data['shipment_element'];
		$id   = $data['shipment_jplugin_id'];

		if (!empty($this->_psType) && !$this->selectedThis($this->_psType, $name, $id))
		{
			return false;
		}

		$floatFields = [
			'weight_start'      => 'VMSHIPMENT_PARCELLOCKER_WEIGHT_START',
			'weight_stop'       => 'VMSHIPMENT_PARCELLOCKER_WEIGHT_STOP',
			'orderamount_start' => 'VMSHIPMENT_PARCELLOCKER_ORDERAMOUNT_START',
			'orderamount_stop'  => 'VMSHIPMENT_PARCELLOCKER_ORDERAMOUNT_STOP',
			'cost'              => 'VMSHIPMENT_PARCELLOCKER_COST',
			'package_fee'       => 'VMSHIPMENT_PARCELLOCKER_PACKAGE_FEE',
			'free_shipment'     => 'VMSHIPMENT_PARCELLOCKER_FREE_SHIPPING_AMOUNT',
		];

		$storedMethod       = null;
		$storedMethodLoaded = false;

		foreach ($floatFields as $field => $fieldLabelKey)
		{
			if (isset($data[$field]))
			{
				$rawValue = trim((string) $data[$field]);

				if ($rawValue === '')
				{
					$data[$field] = '';
					continue;
				}

				$normalized = $this->normalizeLocalizedDecimalString($rawValue);

				if ($normalized === null)
				{
					// VirtueMart ignores this hook's return value and saves $data anyway. Emptying the
					// field would fail open (no weight/amount limit, zero cost), so keep the saved value.
					if (!$storedMethodLoaded)
					{
						$storedMethod       = $this->loadStoredMethod((int) ($data['virtuemart_shipmentmethod_id'] ?? 0));
						$storedMethodLoaded = true;
					}

					$previous     = $storedMethod !== null ? ($storedMethod->$field ?? '') : '';
					$data[$field] = is_scalar($previous) ? trim((string) $previous) : '';
					vmWarn(vmText::sprintf('VMSHIPMENT_PARCELLOCKER_NUMERIC_INVALID', vmText::_($fieldLabelKey)));
				}
				else
				{
					$data[$field] = $normalized;
				}
			}
		}

		$data['nbproducts_start'] = (int) ($data['nbproducts_start'] ?? 0);
		$data['nbproducts_stop']  = (int) ($data['nbproducts_stop'] ?? 0);

		if (isset($data['button_style']))
		{
			$data['button_style'] = $this->normalizeButtonStyle((string) $data['button_style']);
		}

		if (isset($data['button_css_class']))
		{
			$data['button_css_class'] = $this->sanitizeCssClasses((string) $data['button_css_class']);
		}

		if (isset($data['inpost_config']))
		{
			$data['inpost_config'] = $this->normalizeGeowidgetConfig((string) $data['inpost_config']);
		}

		return $this->setOnTablePluginParams($name, $id, $table);
	}

	/**
	 * Load the currently saved shipment method (bypassing VirtueMart's method cache).
	 *
	 * @param   integer  $methodId  Shipment method ID; 0 for a method that is being created
	 *
	 * @return  object|null
	 */
	private function loadStoredMethod(int $methodId): ?object
	{
		if ($methodId <= 0)
		{
			return null;
		}

		try
		{
			$stored = $this->getVmPluginMethod($methodId, false);
		}
		catch (\Throwable $e)
		{
			vmdebug('Parcel locker: could not load saved shipment method ' . $methodId . ': ' . $e->getMessage());

			return null;
		}

		return is_object($stored) ? $stored : null;
	}

	/**
	 * Normalize an InPost GeoWidget configuration mode against the supported whitelist.
	 *
	 * @param   string  $config  Raw GeoWidget config mode
	 *
	 * @return  string
	 */
	private function normalizeGeowidgetConfig(string $config): string
	{
		$trimmed = trim($config);

		return in_array($trimmed, self::ALLOWED_GEOWIDGET_CONFIGS, true)
			? $trimmed
			: self::DEFAULT_GEOWIDGET_CONFIG;
	}

	/**
	 * Normalize a map button preset name against the supported whitelist.
	 *
	 * @param   string  $style  Raw style preset value
	 *
	 * @return  string
	 */
	private function normalizeButtonStyle(string $style): string
	{
		$normalized = strtolower(trim($style));

		return in_array($normalized, self::ALLOWED_BUTTON_STYLES, true)
			? $normalized
			: self::DEFAULT_BUTTON_STYLE;
	}

	/**
	 * Strip HTML/scripts and restrict custom button CSS classes to safe whitespace-delimited tokens.
	 *
	 * Preserves Tailwind CSS utility tokens (colons, slashes, dots, brackets, exclamation marks)
	 * while rejecting tokens containing quotes, angle brackets, backticks, or control characters.
	 *
	 * @param   string  $rawClasses  Raw user-supplied CSS class list
	 *
	 * @return  string
	 */
	private function sanitizeCssClasses(string $rawClasses): string
	{
		$cleaned = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $rawClasses) ?? $rawClasses;
		$tokens  = preg_split('/\s+/u', trim($cleaned));

		if ($tokens === false)
		{
			return '';
		}

		$valid = [];
		$seen  = [];
		$len   = 0;

		foreach ($tokens as $token)
		{
			if ($token === '' || preg_match('/["\'<>`\x00-\x1F\x7F]/', $token) === 1)
			{
				continue;
			}

			if (isset($seen[$token]))
			{
				continue;
			}

			$addedLen = ($valid === [] ? 0 : 1) + strlen($token);

			if ($len + $addedLen > self::MAX_BUTTON_CSS_CLASS_LENGTH)
			{
				break;
			}

			$seen[$token] = true;
			$valid[]      = $token;
			$len         += $addedLen;
		}

		return implode(' ', $valid);
	}

	/**
	 * Resolve CSS classes for the map open and close buttons from custom override or preset.
	 *
	 * @param   string  $style          Button preset name
	 * @param   string  $customClasses  Optional custom CSS class string
	 *
	 * @return  array<string, string>
	 */
	private function resolveButtonClasses(string $style, string $customClasses): array
	{
		$sanitizedCustom = $this->sanitizeCssClasses($customClasses);

		if ($sanitizedCustom !== '')
		{
			return [
				'open'  => $sanitizedCustom . ' parcellocker-btn-custom parcellocker-btn-open',
				'close' => $sanitizedCustom . ' parcellocker-btn-custom parcellocker-btn-close',
			];
		}

		$presets = [
			'primary'   => [
				'open'  => 'btn btn-primary parcellocker-btn parcellocker-btn-open parcellocker-style-primary',
				'close' => 'btn btn-secondary parcellocker-btn parcellocker-btn-close parcellocker-style-secondary',
			],
			'secondary' => [
				'open'  => 'btn btn-secondary parcellocker-btn parcellocker-btn-open parcellocker-style-secondary',
				'close' => 'btn btn-outline-secondary parcellocker-btn parcellocker-btn-close parcellocker-style-outline-secondary',
			],
			'outline'   => [
				'open'  => 'btn btn-outline-primary parcellocker-btn parcellocker-btn-open parcellocker-style-outline',
				'close' => 'btn btn-outline-secondary parcellocker-btn parcellocker-btn-close parcellocker-style-outline-secondary',
			],
			'inpost'    => [
				'open'  => 'btn parcellocker-btn parcellocker-btn-open parcellocker-style-inpost',
				'close' => 'btn btn-secondary parcellocker-btn parcellocker-btn-close parcellocker-style-secondary',
			],
			'link'      => [
				'open'  => 'btn btn-link parcellocker-btn-link parcellocker-btn-open',
				'close' => 'btn btn-link parcellocker-btn-link parcellocker-btn-close',
			],
		];

		return $presets[$this->normalizeButtonStyle($style)];
	}

	/**
	 * Strip HTML tags and control characters, collapse whitespace, and enforce DB column limits.
	 *
	 * @param   string   $value      Raw input value
	 * @param   integer  $maxLength  Maximum allowed UTF-8 character length
	 *
	 * @return  string
	 */
	private function sanitizeLockerValue(string $value, int $maxLength): string
	{
		if (function_exists('mb_scrub'))
		{
			$value = mb_scrub($value, 'UTF-8');
		}

		$cleaned = strip_tags($value);
		$cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $cleaned) ?? $cleaned;
		$cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned;
		$cleaned = trim($cleaned);

		if ($cleaned === '')
		{
			return '';
		}

		if (function_exists('mb_substr'))
		{
			return mb_substr($cleaned, 0, $maxLength, 'UTF-8');
		}

		return substr($cleaned, 0, $maxLength);
	}

	/**
	 * Escape a string for safe inclusion in HTML text and quoted attributes.
	 *
	 * @param   string  $value  Raw text to escape
	 *
	 * @return  string
	 */
	private function escapeHtml(string $value): string
	{
		return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/**
	 * Escape a string for HTML attributes/text and encode lowercase 'input' and 'label'
	 * so VirtueMart 4's BS5 str_replace(['input', 'label'], ...) does not corrupt values.
	 *
	 * @param   string  $value  Raw text to escape
	 *
	 * @return  string
	 */
	private function escapeVmBs5Attr(string $value): string
	{
		$escaped = $this->escapeHtml($value);

		return str_replace(['input', 'label'], ['&#105;nput', '&#108;abel'], $escaped);
	}

	/**
	 * Convert localized decimal strings (comma, dot, or thousands separators) into floats.
	 *
	 * @param   mixed  $value  Raw numeric configuration value
	 *
	 * @return  float
	 */
	private function normalizeFloat(mixed $value): float
	{
		return $this->parseLocalizedFloat($value) ?? 0.0;
	}

	/**
	 * Parse a localized numeric value into a float, falling back to legacy decimal parsing
	 * at runtime for already-stored single-separator 3-digit values.
	 *
	 * @param   mixed  $value  Raw numeric value
	 *
	 * @return  float|null
	 */
	private function parseLocalizedFloat(mixed $value): ?float
	{
		if ($value === null)
		{
			return 0.0;
		}

		if (is_int($value) || is_float($value))
		{
			return (float) $value;
		}

		$cleaned = $this->stripNumericSpaces((string) $value);

		if ($cleaned === '')
		{
			return 0.0;
		}

		$normalized = $this->normalizeLocalizedDecimalString($cleaned);

		if ($normalized !== null)
		{
			return (float) $normalized;
		}

		if (preg_match(self::AMBIGUOUS_NUMBER_PATTERN, $cleaned) === 1)
		{
			vmdebug('Parcel locker: ambiguous stored numeric value ' . $cleaned . ' interpreted as decimal');

			return (float) str_replace(',', '.', $cleaned);
		}

		return null;
	}

	/**
	 * Normalize a localized numeric input string into a canonical decimal string (or null if invalid/ambiguous).
	 *
	 * @param   mixed  $value  Raw numeric value
	 *
	 * @return  string|null
	 */
	private function normalizeLocalizedDecimalString(mixed $value): ?string
	{
		if ($value === null)
		{
			return '';
		}

		if (is_int($value) || is_float($value))
		{
			return (string) $value;
		}

		$cleaned = $this->stripNumericSpaces((string) $value);

		if ($cleaned === '')
		{
			return '';
		}

		if (preg_match('/^[+-]?[0-9.,]+$/', $cleaned) !== 1 || preg_match('/\d/', $cleaned) !== 1)
		{
			return null;
		}

		// Reject ambiguous single separator followed by exactly three digits (e.g. "1.000", "1,000").
		if (preg_match(self::AMBIGUOUS_NUMBER_PATTERN, $cleaned) === 1)
		{
			return null;
		}

		$hasDot   = str_contains($cleaned, '.');
		$hasComma = str_contains($cleaned, ',');

		if ($hasDot && $hasComma)
		{
			$lastDot   = (int) strrpos($cleaned, '.');
			$lastComma = (int) strrpos($cleaned, ',');
			$decSep    = $lastComma > $lastDot ? ',' : '.';
			$thouSep   = $decSep === ',' ? '.' : ',';

			if (substr_count($cleaned, $decSep) !== 1)
			{
				return null;
			}

			[$intPart, $fracPart] = explode($decSep, $cleaned, 2);

			if (preg_match('/^\d+$/', $fracPart) !== 1)
			{
				return null;
			}

			$thouPattern = '/^[+-]?\d{1,3}(?:\\' . $thouSep . '\d{3})+$/';

			if (preg_match($thouPattern, $intPart) !== 1)
			{
				return null;
			}

			return str_replace($thouSep, '', $intPart) . '.' . $fracPart;
		}

		if ($hasComma)
		{
			$commaCount = substr_count($cleaned, ',');

			if ($commaCount > 1)
			{
				if (preg_match('/^[+-]?\d{1,3}(?:,\d{3})+$/', $cleaned) !== 1)
				{
					return null;
				}

				return str_replace(',', '', $cleaned);
			}

			if (preg_match('/^[+-]?\d+,\d+$/', $cleaned) !== 1)
			{
				return null;
			}

			return str_replace(',', '.', $cleaned);
		}

		if ($hasDot)
		{
			$dotCount = substr_count($cleaned, '.');

			if ($dotCount > 1)
			{
				if (preg_match('/^[+-]?\d{1,3}(?:\.\d{3})+$/', $cleaned) !== 1)
				{
					return null;
				}

				return str_replace('.', '', $cleaned);
			}

			if (preg_match('/^[+-]?\d+\.\d+$/', $cleaned) !== 1)
			{
				return null;
			}

			return $cleaned;
		}

		if (preg_match('/^[+-]?\d+$/', $cleaned) !== 1)
		{
			return null;
		}

		return $cleaned;
	}

	/**
	 * Strip ASCII whitespace, non-breaking spaces (U+00A0), and narrow non-breaking spaces (U+202F).
	 *
	 * @param   string  $value  Raw input string
	 *
	 * @return  string
	 */
	private function stripNumericSpaces(string $value): string
	{
		return str_replace([' ', "\t", "\n", "\r", "\u{00A0}", "\u{202F}"], '', trim($value));
	}

	/**
	 * Retrieve sanitized parcel locker code from the active session.
	 *
	 * @return  string
	 */
	private function getSessionLockerCode(): string
	{
		$session = Factory::getApplication()->getSession();

		return $this->sanitizeLockerValue(
			(string) $session->get(self::SESSION_KEY_CODE, ''),
			self::MAX_LOCKER_CODE_LENGTH
		);
	}

	/**
	 * Retrieve sanitized parcel locker address from the active session.
	 *
	 * @return  string
	 */
	private function getSessionLockerAddress(): string
	{
		$session = Factory::getApplication()->getSession();

		return $this->sanitizeLockerValue(
			(string) $session->get(self::SESSION_KEY_ADDRESS, ''),
			self::MAX_LOCKER_ADDRESS_LENGTH
		);
	}

	/**
	 * Store sanitized parcel locker code and address in the active session.
	 *
	 * @param   string  $code     Sanitized locker code
	 * @param   string  $address  Sanitized locker address
	 *
	 * @return  void
	 */
	private function setSessionLocker(string $code, string $address): void
	{
		$session = Factory::getApplication()->getSession();
		$session->set(self::SESSION_KEY_CODE, $code);
		$session->set(self::SESSION_KEY_ADDRESS, $address);
		$session->remove(self::SESSION_KEY_CONFIRMED_ORDER);
	}

	/**
	 * Remove all parcel locker state keys from the active session without touching other session data.
	 *
	 * @return  void
	 */
	private function clearSessionLocker(): void
	{
		$session = Factory::getApplication()->getSession();
		$session->remove(self::SESSION_KEY_CODE);
		$session->remove(self::SESSION_KEY_ADDRESS);
		$session->remove(self::SESSION_KEY_CONFIRMED_ORDER);
	}

	/**
	 * Clear a locker that was already attached to a confirmed order once the cart moves past that order.
	 *
	 * @param   VirtueMartCart  $cart  Active shopping cart
	 *
	 * @return  void
	 */
	private function clearStaleConfirmedLocker(VirtueMartCart $cart): void
	{
		$session          = Factory::getApplication()->getSession();
		$confirmedOrderId = (int) $session->get(self::SESSION_KEY_CONFIRMED_ORDER, 0);

		if ($confirmedOrderId <= 0)
		{
			return;
		}

		$cartOrderId = (int) ($cart->virtuemart_order_id ?? 0);

		if ($cartOrderId !== $confirmedOrderId)
		{
			$this->clearSessionLocker();
		}
	}

	/**
	 * Read locker code and address from POST for the specified method ID and update session state.
	 *
	 * @param   integer  $methodId  Shipment method ID
	 *
	 * @return  void
	 */
	private function saveLockerFromPost(int $methodId): void
	{
		$app            = Factory::getApplication();
		$post           = $app->getInput()->post;
		$postedMethodId = $post->getInt('virtuemart_shipmentmethod_id', 0);

		if ($postedMethodId > 0 && $postedMethodId !== $methodId)
		{
			return;
		}

		$codeField = 'parcellocker_' . $methodId;

		if (!$post->exists($codeField))
		{
			return;
		}

		$code = $this->sanitizeLockerValue($post->getString($codeField, ''), self::MAX_LOCKER_CODE_LENGTH);

		if ($code === '')
		{
			$this->clearSessionLocker();

			return;
		}

		$addrField = 'parcellocker_addr_' . $methodId;
		$addr      = $post->exists($addrField)
			? $this->sanitizeLockerValue($post->getString($addrField, ''), self::MAX_LOCKER_ADDRESS_LENGTH)
			: '';

		$this->setSessionLocker($code, $addr);
	}

	/**
	 * Map active Joomla language tag to a GeoWidget-supported language code.
	 *
	 * @return  string
	 */
	private function getGeowidgetLanguage(): string
	{
		$language = Factory::getApplication()->getLanguage();
		$tag      = $language !== null ? strtolower(trim($language->getTag())) : '';

		if ($tag === '')
		{
			return 'pl';
		}

		$prefix = explode('-', str_replace('_', '-', $tag))[0];

		if (in_array($prefix, ['pl', 'uk', 'en'], true))
		{
			return $prefix;
		}

		return 'en';
	}

	/**
	 * Fetch stored shipment row for the given VirtueMart order ID via VirtueMart's cached getter.
	 *
	 * @param   integer  $virtuemartOrderId  Order ID
	 *
	 * @return  \stdClass|null
	 */
	private function getOrderShipmentRecord(int $virtuemartOrderId): ?\stdClass
	{
		if ($virtuemartOrderId <= 0)
		{
			return null;
		}

		$row = $this->getDataByOrderId($virtuemartOrderId);

		return $row instanceof \stdClass ? $row : null;
	}

	/**
	 * Append the escaped locker code and address to an order's shipment name.
	 *
	 * @param   string          $shipmentName  Shipment method name as stored with the order
	 * @param   \stdClass|null  $shipinfo      Stored shipment record
	 *
	 * @return  string
	 */
	private function appendLockerHtml(string $shipmentName, ?\stdClass $shipinfo): string
	{
		$lockerCode    = '';
		$lockerAddress = '';

		if ($shipinfo !== null)
		{
			$lockerCode    = $this->sanitizeLockerValue((string) ($shipinfo->locker_code ?? ''), self::MAX_LOCKER_CODE_LENGTH);
			$lockerAddress = $this->sanitizeLockerValue((string) ($shipinfo->locker_address ?? ''), self::MAX_LOCKER_ADDRESS_LENGTH);
		}

		if ($lockerCode === '')
		{
			return $shipmentName;
		}

		$details = $this->escapeHtml($lockerCode);

		if ($lockerAddress !== '')
		{
			$details .= ', ' . $this->escapeHtml($lockerAddress);
		}

		return $shipmentName
			. ' <b class="parcellocker_title">'
			. $this->escapeHtml(vmText::_('VMSHIPMENT_PARCELLOCKER_CLIENT_LOCKER'))
			. ': ' . $details . '</b>';
	}

	/**
	 * Calculate total cart weight in the requested unit without relying on VirtueMart's single-unit cache.
	 *
	 * @param   VirtueMartCart  $cart          Active shopping cart
	 * @param   string          $toWeightUnit  Target weight unit (e.g. KG, G)
	 *
	 * @return  float
	 */
	private function calculateOrderWeight(VirtueMartCart $cart, string $toWeightUnit): float
	{
		$unit = trim($toWeightUnit) !== '' ? trim($toWeightUnit) : 'KG';

		if (empty($cart->products) || !is_iterable($cart->products))
		{
			return (float) $this->getOrderWeight($cart, $unit);
		}

		if (!class_exists('ShopFunctions'))
		{
			require JPATH_VM_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'shopfunctions.php';
		}

		$hasProductWeight = false;
		$totalWeight      = 0.0;

		foreach ($cart->products as $product)
		{
			if (!is_object($product) || !property_exists($product, 'product_weight'))
			{
				continue;
			}

			$hasProductWeight = true;
			$rawWeight        = $this->normalizeFloat($product->product_weight ?? 0);
			$quantity         = (float) ($product->quantity ?? 0);
			$productUnit      = (string) ($product->product_weight_uom ?? $unit);

			if ($rawWeight > 0.0 && $quantity > 0.0)
			{
				$totalWeight += (float) ShopFunctions::convertWeightUnit($rawWeight, $productUnit, $unit) * $quantity;
			}
		}

		if (!$hasProductWeight)
		{
			return (float) $this->getOrderWeight($cart, $unit);
		}

		return $totalWeight;
	}

	/**
	 * Convert a scalar or array parameter of entity IDs into positive unique integers.
	 *
	 * @param   mixed  $raw  Raw scalar or list of IDs
	 *
	 * @return  array<int, int>
	 */
	private function normalizeIntList(mixed $raw): array
	{
		if (empty($raw))
		{
			return [];
		}

		$items  = is_array($raw) ? $raw : [$raw];
		$result = [];

		foreach ($items as $item)
		{
			$id = (int) $item;

			if ($id > 0)
			{
				$result[] = $id;
			}
		}

		return array_values(array_unique($result));
	}
}
