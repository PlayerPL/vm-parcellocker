<?php
/**
 * Minimal PHPStan stubs for Joomla 5 and VirtueMart 4 APIs used by the plugin.
 *
 * @package     Parcel Locker Shipping for VirtueMart (InPost)
 * @license     GNU General Public License version 2; see LICENSE
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Joomla\CMS\WebAsset {
    class WebAssetManager
    {
        /**
         * @param   array<string, mixed>  $options
         * @param   array<string, mixed>  $attributes
         * @param   array<int, string>    $dependencies
         */
        public function registerAndUseStyle(
            string $name,
            string $uri,
            array $options = [],
            array $attributes = [],
            array $dependencies = []
        ): self {
            return $this;
        }

        /**
         * @param   array<string, mixed>  $options
         * @param   array<string, mixed>  $attributes
         * @param   array<int, string>    $dependencies
         */
        public function registerAndUseScript(
            string $name,
            string $uri,
            array $options = [],
            array $attributes = [],
            array $dependencies = []
        ): self {
            return $this;
        }

        /**
         * @param   array<string, mixed>  $options
         * @param   array<string, mixed>  $attributes
         * @param   array<int, string>    $dependencies
         */
        public function addInlineStyle(
            string $content,
            array $options = [],
            array $attributes = [],
            array $dependencies = []
        ): self {
            return $this;
        }

        /**
         * @param   array<string, mixed>  $options
         * @param   array<string, mixed>  $attributes
         * @param   array<int, string>    $dependencies
         */
        public function addInlineScript(
            string $content,
            array $options = [],
            array $attributes = [],
            array $dependencies = []
        ): self {
            return $this;
        }
    }
}

namespace Joomla\CMS\Document {
    use Joomla\CMS\WebAsset\WebAssetManager;

    class Document
    {
    }

    class HtmlDocument extends Document
    {
        public function getWebAssetManager(): WebAssetManager
        {
            return new WebAssetManager();
        }
    }
}

namespace Joomla\CMS\HTML {
    class HTMLHelper
    {
        public static function _(string $key, mixed ...$args): mixed
        {
            return '';
        }
    }
}

namespace Joomla\CMS\Filter {
    class InputFilter
    {
        public const ONLY_ALLOW_DEFINED_TAGS = 0;

        public const ONLY_BLOCK_DEFINED_TAGS = 1;

        public const ONLY_ALLOW_DEFINED_ATTRIBUTES = 0;

        public const ONLY_BLOCK_DEFINED_ATTRIBUTES = 1;

        /**
         * @param   array<int, string>  $tagsArray
         * @param   array<int, string>  $attrArray
         */
        public static function getInstance(
            array $tagsArray = [],
            array $attrArray = [],
            int $tagsMethod = 0,
            int $attrMethod = 0,
            int $xssAuto = 1,
            int $stripUSC = 0
        ): self {
            return new self();
        }

        public function clean(mixed $source, string $type = 'string'): mixed
        {
            return $source;
        }
    }
}

namespace Joomla\CMS\Language {
    class Language
    {
        public function getTag(): string
        {
            return 'en-GB';
        }
    }
}

namespace Joomla\Input {
    class Input
    {
        public Input $post;

        /** Joomla returns the $_SERVER input through Input::__get('server'). */
        public Input $server;

        public function exists(string $name): bool
        {
            return false;
        }

        public function getString(string $name, string $default = ''): string
        {
            return $default;
        }

        public function getInt(string $name, int $default = 0): int
        {
            return $default;
        }

        public function getCmd(string $name, string $default = ''): string
        {
            return $default;
        }
    }
}

namespace Joomla\Session {
    interface SessionInterface
    {
        public function get(string $name, mixed $default = null): mixed;

        public function set(string $name, mixed $value = null): mixed;

        public function has(string $name): bool;

        public function remove(string $name): mixed;

        public function clear(): void;
    }
}

namespace Joomla\CMS\Application {
    use Joomla\CMS\Document\Document;
    use Joomla\CMS\Language\Language;
    use Joomla\Input\Input;
    use Joomla\Session\SessionInterface;

    interface CMSApplicationInterface
    {
        public function getInput(): Input;

        public function getSession(): SessionInterface;

        public function getDocument(): Document;

        public function getLanguage(): ?Language;

        public function isClient(string $identifier): bool;

        public function enqueueMessage(string $msg, string $type = 'message'): void;
    }
}

namespace Joomla\CMS\Installer {
    class InstallerAdapter
    {
    }

    interface InstallerScriptInterface
    {
        public function install(InstallerAdapter $adapter): bool;

        public function update(InstallerAdapter $adapter): bool;

        public function uninstall(InstallerAdapter $adapter): bool;

        public function preflight(string $type, InstallerAdapter $adapter): bool;

        public function postflight(string $type, InstallerAdapter $adapter): bool;
    }
}

namespace Joomla\DI {
    class Container
    {
        /**
         * @template T of object
         *
         * @param   class-string<T>|string  $id
         *
         * @return  ($id is class-string<T> ? T : mixed)
         */
        public function get(string $id): mixed
        {
            return null;
        }

        public function set(string $id, mixed $value, bool $shared = false, bool $protected = false): self
        {
            return $this;
        }
    }

    interface ServiceProviderInterface
    {
        public function register(Container $container): void;
    }
}

namespace Joomla\Database {
    interface QueryInterface
    {
        /**
         * @param   array<int, string>|string  $columns
         */
        public function select(array|string $columns): self;

        public function from(string $table, ?string $alias = null): self;

        /**
         * @param   array<int, string>|string  $conditions
         */
        public function where(array|string $conditions, string $glue = 'AND'): self;
    }

    interface DatabaseInterface
    {
        public function getQuery(bool $new = false): QueryInterface;

        /**
         * @param   array<int, string>|string       $name
         * @param   array<int, string>|string|null  $as
         *
         * @return  ($name is string ? string : array<int, string>)
         */
        public function quoteName(array|string $name, array|string|null $as = null): array|string;

        /**
         * @param   array<int, string>|string  $text
         *
         * @return  ($text is string ? string : array<int, string>)
         */
        public function quote(array|string $text, bool $escape = true): array|string;

        public function setQuery(QueryInterface|string $query, int $offset = 0, int $limit = 0): self;

        public function execute(): bool;

        public function loadObject(): ?\stdClass;

        /**
         * @return  array<int, string>
         */
        public function getTableList(): array;

        /**
         * @return  array<string, \stdClass|string>
         */
        public function getTableColumns(string $table, bool $typeOnly = true): array;

        public function replacePrefix(string $sql, string $prefix = '#__'): string;
    }

    interface DatabaseAwareInterface
    {
        public function setDatabase(DatabaseInterface $db): void;
    }

    trait DatabaseAwareTrait
    {
        private ?DatabaseInterface $databaseAwareTraitDatabase = null;

        protected function getDatabase(): DatabaseInterface
        {
            if ($this->databaseAwareTraitDatabase === null) {
                throw new \RuntimeException('Database not set');
            }

            return $this->databaseAwareTraitDatabase;
        }

        public function setDatabase(DatabaseInterface $db): void
        {
            $this->databaseAwareTraitDatabase = $db;
        }
    }
}

namespace Joomla\CMS {
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\DI\Container;

    class Factory
    {
        public static function getApplication(): CMSApplicationInterface
        {
            throw new \RuntimeException('Stub');
        }

        public static function getContainer(): Container
        {
            throw new \RuntimeException('Stub');
        }
    }
}

namespace {
    define('_JEXEC', 1);
    define('JPATH_VM_PLUGINS', (string) getenv('JPATH_VM_PLUGINS'));
    define('JPATH_VM_ADMINISTRATOR', (string) getenv('JPATH_VM_ADMINISTRATOR'));
    define('VMPATH_PLUGINLIBS', (string) getenv('VMPATH_PLUGINLIBS'));

    class VirtueMartCart
    {
        public int|string|null $virtuemart_shipmentmethod_id = 0;

        public int|string|false|null $virtuemart_order_id = false;

        public bool $automaticSelectedShipment = false;

        public int|string $vendorId = 1;

        /**
         * @var array<string, mixed>|null
         */
        public ?array $cartPrices = [];

        /**
         * @var mixed
         */
        public mixed $products = [];

        /**
         * @var array<string, mixed>|int
         */
        public array|int $ST = 0;

        /**
         * @var array<string, mixed>|int
         */
        public array|int $BT = [];

        public bool $_redirect_disabled = false;

        /**
         * @return array<string, mixed>|int
         */
        public function getST(): array|int
        {
            return [];
        }

        public function __get(string $name): mixed
        {
            return null;
        }
    }

    class vmPSPlugin
    {
        protected bool $_loggable = false;

        protected string $_tablepkey = 'id';

        protected string $_tableId = 'id';

        protected string $_tablename = '';

        protected string $_configTableFieldName = '';

        protected string $_idName = 'virtuemart_shipmentmethod_id';

        protected string $_psType = 'shipment';

        protected string $_type = 'vmshipment';

        /**
         * @var array<int, string>
         */
        protected array $tableFields = [];

        /**
         * @var array<int, \stdClass>
         */
        protected array $methods = [];

        protected ?\stdClass $_currentMethod = null;

        /**
         * @param   object                $subject
         * @param   array<string, mixed>  $config
         */
        public function __construct(&$subject, $config)
        {
        }

        /**
         * @return  array<string, mixed>
         */
        protected function getVarsToPush(): array
        {
            return [];
        }

        /**
         * @param   array<string, mixed>  $varsToPush
         */
        protected function addVarsToPushCore(array &$varsToPush, int $type = 0): void
        {
        }

        /**
         * @param   array<string, mixed>  $varsToPush
         */
        protected function setConfigParameterable(string $fieldName, array $varsToPush): void
        {
        }

        /**
         * @var array<int, string>
         */
        protected array $_toConvert = [];

        /**
         * @param   array<int, string>  $toConvert
         */
        protected function setConvertable(array $toConvert): void
        {
            $this->_toConvert = $toConvert;
        }

        /**
         * @param   \stdClass  $method
         *
         * @return  void
         */
        public function convertToVendorCurrency(&$method)
        {
        }

        /**
         * @param   array<string, string>|false  $tableFields
         */
        protected function createTableSQL(string $tableComment, array|false $tableFields = false): string
        {
            return '';
        }

        protected function getVmPluginMethod(int|string $method_id, bool $cache = true): \stdClass|false
        {
            return false;
        }

        protected function selectedThisElement(string $element): bool
        {
            return false;
        }

        protected function selectedThisByMethodId(int|string $id): bool
        {
            return false;
        }

        protected function selectedThis(string $psType, string $name, int|string $id): bool
        {
            return false;
        }

        protected function getOrderWeight(VirtueMartCart $cart, string $to_weight_unit): float
        {
            return 0.0;
        }

        /**
         * @param   array<string, mixed>  $values
         *
         * @return  array<string, mixed>|int|false
         */
        protected function storePSPluginInternalData(array &$values, string|int $primaryKey = 0, bool $preload = false): array|int|false
        {
            return false;
        }

        protected function getDataByOrderId(int|string $virtuemart_order_id): \stdClass|false
        {
            return false;
        }

        protected function onShowOrderFE(int|string $virtuemart_order_id, int|string $virtuemart_shipmentmethod_id, string &$shipment_name): void
        {
        }

        protected function onShowOrderPrint(string $order_number, int|string $method_id): ?string
        {
            return null;
        }

        protected function getHtmlHeaderBE(): string
        {
            return '';
        }

        protected function getHtmlRowBE(string $key, mixed $value): string
        {
            return '';
        }

        /**
         * @param   array<int, string>|string  $logo_list
         */
        protected function displayLogos(array|string $logo_list): string
        {
            return '';
        }

        protected function OnSelectCheck(VirtueMartCart &$cart): bool
        {
            return true;
        }

        /**
         * @param   VirtueMartCart  $cart
         * @param   array<mixed>    $cart_prices
         * @param   int             $shipCounter
         *
         * @return  array<int, int>|null
         */
        protected function onCheckAutomaticSelected(VirtueMartCart $cart, array $cart_prices = [], int &$shipCounter = 0): ?array
        {
            return null;
        }

        /**
         * @param   array<int, array<int, string>>  $htmlIn
         */
        protected function displayListFE(VirtueMartCart $cart, int $selected = 0, array &$htmlIn = []): bool
        {
            return true;
        }

        /**
         * @param   array<string, mixed>  $cart_prices
         */
        protected function onSelectedCalculatePrice(VirtueMartCart $cart, array &$cart_prices, string &$cart_prices_name): ?bool
        {
            return true;
        }

        protected function onStoreInstallPluginTable(int|string $jplugin_id, string $name = ''): mixed
        {
            return true;
        }

        /**
         * @param   array<string, mixed>  $data
         */
        protected function declarePluginParams(string $psType, array &$data): bool
        {
            return true;
        }

        protected function setOnTablePluginParams(string $name, int|string $id, \stdClass &$table): bool
        {
            return true;
        }
    }

    class vmJsApi
    {
        public static function addJScript(string $name, string $script = '', bool $defer = true, bool $async = false, bool $inline = false, string $ver = ''): void
        {
        }
    }

    class vmText
    {
        public static function _(string $string): string
        {
            return $string;
        }

        public static function sprintf(string $string, mixed ...$args): string
        {
            return $string;
        }
    }

    class CurrencyDisplay
    {
        public static function getInstance(): self
        {
            return new self();
        }

        public function priceDisplay(float|int|string|null $price): string
        {
            return (string) $price;
        }
    }

    class ShopFunctions
    {
        /**
         * @return  array<string, mixed>|false
         */
        public static function getTaxByID(int|string|null $id): array|false
        {
            return false;
        }

        public static function renderWeightUnit(?string $unit): string
        {
            return (string) $unit;
        }

        public static function convertWeightUnit(float|int|string|null $value, ?string $from, ?string $to): float|string
        {
            return (float) $value;
        }
    }

    function vmdebug(string $debugdescr, mixed $debugvalues = ''): void
    {
    }

    function vmWarn(string $message, string $title = ''): void
    {
    }

    function vmError(string $message, string $title = ''): void
    {
    }
}
