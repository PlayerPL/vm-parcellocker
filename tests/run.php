<?php
/**
 * Offline test suite for plgVmShipmentParcellocker, manifest XML, and language files.
 *
 * @package     Parcel Locker Shipping for VirtueMart (InPost)
 * @license     GNU General Public License version 2; see LICENSE
 * SPDX-License-Identifier: GPL-2.0-only
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Minimal in-memory Joomla 5 + VirtueMart 4 test doubles
// ---------------------------------------------------------------------------

namespace Joomla\CMS\WebAsset {
    class WebAssetManager
    {
        /** @var array<int, array<string, mixed>> */
        public array $styles = [];

        /** @var array<int, array<string, mixed>> */
        public array $scripts = [];

        /** @var array<int, string> */
        public array $inlineStyles = [];

        /** @var array<int, string> */
        public array $inlineScripts = [];

        public function registerAndUseStyle(string $name, string $uri, array $options = [], array $attributes = [], array $dependencies = []): self
        {
            $this->styles[] = compact('name', 'uri', 'options', 'attributes', 'dependencies');
            return $this;
        }

        public function registerAndUseScript(string $name, string $uri, array $options = [], array $attributes = [], array $dependencies = []): self
        {
            $this->scripts[] = compact('name', 'uri', 'options', 'attributes', 'dependencies');
            return $this;
        }

        public function addInlineStyle(string $content, array $options = [], array $attributes = [], array $dependencies = []): self
        {
            $this->inlineStyles[] = $content;
            return $this;
        }

        public function addInlineScript(string $content, array $options = [], array $attributes = [], array $dependencies = []): self
        {
            $this->inlineScripts[] = $content;
            return $this;
        }
    }
}

namespace Joomla\CMS\Document {
    use Joomla\CMS\WebAsset\WebAssetManager;

    class Document
    {
    }

    class JsonDocument extends Document
    {
    }

    class HtmlDocument extends Document
    {
        public WebAssetManager $wa;

        public function __construct()
        {
            $this->wa = new WebAssetManager();
        }

        public function getWebAssetManager(): WebAssetManager
        {
            return $this->wa;
        }
    }
}

namespace Joomla\CMS\HTML {
    class HTMLHelper
    {
        public static function _(string $key, mixed ...$args): mixed
        {
            $file = (string) ($args[0] ?? '');
            if ($key === 'stylesheet') {
                return '/media/' . preg_replace('#^([^/]+)/#', '$1/css/', $file) . '?v=1.0.0';
            }
            if ($key === 'script') {
                return '/media/' . preg_replace('#^([^/]+)/#', '$1/js/', $file) . '?v=1.0.0';
            }
            return $file;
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

        /** @var array<int, string> */
        public array $blockedTags = [
            'applet', 'body', 'bgsound', 'base', 'basefont', 'canvas', 'embed',
            'frame', 'frameset', 'head', 'html', 'id', 'iframe', 'ilayer',
            'layer', 'link', 'meta', 'name', 'object', 'script', 'style',
            'title', 'xml',
        ];

        /** @var array<int, string> */
        public array $blockedAttributes = [
            'action', 'background', 'codebase', 'dynsrc', 'formaction', 'lowsrc', 'style',
        ];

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
            $str = (string) $source;

            // Strip blocked tags while preserving inner text (matches Joomla\Filter\InputFilter blacklist mode)
            $blockedPattern = '/<\/?(?:' . implode('|', $this->blockedTags) . ')\b[^>]*>/is';
            $str = preg_replace($blockedPattern, '', $str) ?? $str;

            // Clean attributes inside remaining HTML tags
            $str = preg_replace_callback(
                '/<([a-zA-Z][a-zA-Z0-9:-]*)(\s[^>]*)?>/s',
                function (array $m): string {
                    $tag = $m[1];
                    $attrs = $m[2] ?? '';
                    if ($attrs === '') {
                        return '<' . $tag . '>';
                    }

                    // Remove on* event handlers
                    $attrs = preg_replace('/\s+on[a-zA-Z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/is', '', $attrs) ?? $attrs;

                    // Remove blocked attributes
                    $blockedAttrPattern = '/\s+(?:' . implode('|', $this->blockedAttributes) . ')\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/is';
                    $attrs = preg_replace($blockedAttrPattern, '', $attrs) ?? $attrs;

                    // Remove javascript:/vbscript:/data:text/html URIs in href/src/xlink:href
                    $attrs = preg_replace(
                        '/\s+(?:href|src|xlink:href)\s*=\s*(?:"\s*(?:javascript|vbscript|data\s*:\s*text\/html)[^"]*"|\'\s*(?:javascript|vbscript|data\s*:\s*text\/html)[^\']*\'|(?:javascript|vbscript|data\s*:\s*text\/html)[^\s>]+)/is',
                        '',
                        $attrs
                    ) ?? $attrs;

                    return '<' . $tag . $attrs . '>';
                },
                $str
            ) ?? $str;

            return $str;
        }
    }
}

namespace Joomla\CMS\Language {
    class Language
    {
        public function __construct(public string $tag = 'pl-PL')
        {
        }

        public function getTag(): string
        {
            return $this->tag;
        }
    }
}

namespace Joomla\Input {
    class Input
    {
        public Input $post;

        public Input $server;

        /** @var array<string, mixed> */
        private array $data;

        public function __construct(array $data = [], ?Input $post = null, ?Input $server = null)
        {
            $this->data   = $data;
            $this->post   = $post ?? $this;
            $this->server = $server ?? $this;
        }

        public function setData(array $data): void
        {
            $this->data = $data;
        }

        public function exists(string $name): bool
        {
            return array_key_exists($name, $this->data);
        }

        public function getString(string $name, string $default = ''): string
        {
            return array_key_exists($name, $this->data) ? (string) $this->data[$name] : $default;
        }

        public function getInt(string $name, int $default = 0): int
        {
            return array_key_exists($name, $this->data) ? (int) $this->data[$name] : $default;
        }

        public function getCmd(string $name, string $default = ''): string
        {
            if (!array_key_exists($name, $this->data)) {
                return $default;
            }
            return (string) preg_replace('/[^A-Za-z0-9._-]/', '', (string) $this->data[$name]);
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

    class MemorySession implements SessionInterface
    {
        /** @var array<string, mixed> */
        public array $store = [];

        public function get(string $name, mixed $default = null): mixed
        {
            if (func_num_args() > 2) {
                throw new \BadMethodCallException('Deprecated 3-argument Session::get() is not allowed.');
            }

            if (str_contains($name, '.')) {
                [$ns, $key] = explode('.', $name, 2);
                return (isset($this->store[$ns]) && is_array($this->store[$ns]) && array_key_exists($key, $this->store[$ns]))
                    ? $this->store[$ns][$key]
                    : $default;
            }

            return array_key_exists($name, $this->store) ? $this->store[$name] : $default;
        }

        public function set(string $name, mixed $value = null): mixed
        {
            if (func_num_args() > 2) {
                throw new \BadMethodCallException('Deprecated 3-argument Session::set() is not allowed.');
            }

            if (str_contains($name, '.')) {
                [$ns, $key] = explode('.', $name, 2);
                if (!isset($this->store[$ns]) || !is_array($this->store[$ns])) {
                    $this->store[$ns] = [];
                }
                $prev = $this->store[$ns][$key] ?? null;
                $this->store[$ns][$key] = $value;
                return $prev;
            }

            $prev = $this->store[$name] ?? null;
            $this->store[$name] = $value;
            return $prev;
        }

        public function has(string $name): bool
        {
            if (func_num_args() > 1) {
                throw new \BadMethodCallException('Extra arguments to Session::has() are not allowed.');
            }

            if (str_contains($name, '.')) {
                [$ns, $key] = explode('.', $name, 2);
                return isset($this->store[$ns]) && is_array($this->store[$ns]) && array_key_exists($key, $this->store[$ns]);
            }

            return array_key_exists($name, $this->store);
        }

        public function remove(string $name): mixed
        {
            if (func_num_args() > 1) {
                throw new \BadMethodCallException('Extra arguments to Session::remove() are not allowed.');
            }

            if (str_contains($name, '.')) {
                [$ns, $key] = explode('.', $name, 2);
                if (!isset($this->store[$ns]) || !is_array($this->store[$ns])) {
                    return null;
                }
                $prev = $this->store[$ns][$key] ?? null;
                unset($this->store[$ns][$key]);
                return $prev;
            }

            $prev = $this->store[$name] ?? null;
            unset($this->store[$name]);
            return $prev;
        }

        public function clear(): void
        {
            if (func_num_args() > 0) {
                throw new \BadMethodCallException('Deprecated arguments to Session::clear() are not allowed.');
            }

            $this->store = [];
        }
    }
}

namespace Joomla\Database {
    interface QueryInterface
    {
        public function select(array|string $columns): self;

        public function from(string $table, ?string $alias = null): self;

        public function where(array|string $conditions, string $glue = 'AND'): self;
    }

    interface DatabaseInterface
    {
        public function getQuery(bool $new = false): QueryInterface;

        public function quoteName(array|string $name, array|string|null $as = null): array|string;

        public function quote(array|string $text, bool $escape = true): array|string;

        public function setQuery(QueryInterface|string $query, int $offset = 0, int $limit = 0): self;

        public function execute(): bool;

        public function loadObject(): ?\stdClass;

        /** @return array<int, string> */
        public function getTableList(): array;

        /** @return array<string, \stdClass|string> */
        public function getTableColumns(string $table, bool $typeOnly = true): array;

        public function replacePrefix(string $sql, string $prefix = '#__'): string;
    }

    class FakeQuery implements QueryInterface
    {
        public string $select = '';

        public string $from = '';

        /** @var array<int, string> */
        public array $where = [];

        public function select(array|string $columns): self
        {
            $this->select = is_array($columns) ? implode(',', $columns) : $columns;
            return $this;
        }

        public function from(string $table, ?string $alias = null): self
        {
            $this->from = $table;
            return $this;
        }

        public function where(array|string $conditions, string $glue = 'AND'): self
        {
            if (is_array($conditions)) {
                $this->where = array_merge($this->where, $conditions);
            } else {
                $this->where[] = $conditions;
            }
            return $this;
        }
    }

    class FakeDatabase implements DatabaseInterface
    {
        public ?\stdClass $nextRow = null;

        public ?FakeQuery $lastQuery = null;

        public string $lastSql = '';

        /** @var array<int, string> */
        public array $executedQueries = [];

        /** @var array<int, string> */
        public array $alterQueries = [];

        /** @var array<int, string> */
        public array $historyInserts = [];

        public bool $failHistoryInsert = false;

        /** @var array<int, string> */
        public array $tableList = ['jos_virtuemart_shipment_plg_parcellocker'];

        /** @var array<string, \stdClass|string> */
        public array $tableColumns = [];

        public function __construct()
        {
            $this->tableColumns = [
                'locker_code'       => (object) ['Field' => 'locker_code', 'Type' => 'varchar(50)', 'Null' => 'NO', 'Default' => ''],
                'locker_address' => (object) ['Field' => 'locker_address', 'Type' => 'varchar(300)', 'Null' => 'NO', 'Default' => ''],
                'order_weight'      => (object) ['Field' => 'order_weight', 'Type' => 'decimal(15,4)', 'Null' => 'YES', 'Default' => null],
            ];
        }

        public function getQuery(bool $new = false): QueryInterface
        {
            return new FakeQuery();
        }

        public function quoteName(array|string $name, array|string|null $as = null): array|string
        {
            if (is_array($name)) {
                return array_map(fn(string $item): string => '`' . $item . '`', $name);
            }
            return '`' . $name . '`';
        }

        public function quote(array|string $text, bool $escape = true): array|string
        {
            if (is_array($text)) {
                return array_map(fn(string $item): string => "'" . addslashes($item) . "'", $text);
            }
            return "'" . addslashes($text) . "'";
        }

        public function setQuery(QueryInterface|string $query, int $offset = 0, int $limit = 0): self
        {
            $this->lastQuery = $query instanceof FakeQuery ? $query : null;
            $this->lastSql = is_string($query) ? $query : '';
            return $this;
        }

        public function execute(): bool
        {
            if ($this->lastSql !== '') {
                if ($this->failHistoryInsert && str_contains($this->lastSql, '#__virtuemart_order_histories')) {
                    throw new \RuntimeException('Simulated order_histories insert failure');
                }

                $this->executedQueries[] = $this->lastSql;

                if (stripos($this->lastSql, 'ALTER TABLE') === 0) {
                    $this->alterQueries[] = $this->lastSql;
                }

                if (str_contains($this->lastSql, '#__virtuemart_order_histories')) {
                    $this->historyInserts[] = $this->lastSql;
                }
            }

            return true;
        }

        public function loadObject(): ?\stdClass
        {
            return $this->nextRow;
        }

        public function getTableList(): array
        {
            return $this->tableList;
        }

        public function getTableColumns(string $table, bool $typeOnly = true): array
        {
            return $this->tableColumns;
        }

        public function replacePrefix(string $sql, string $prefix = '#__'): string
        {
            return str_replace($prefix, 'jos_', $sql);
        }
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
        /** @var array<string, mixed> */
        private array $services = [];

        public function set(string $id, mixed $service, bool $shared = false, bool $protected = false): self
        {
            $this->services[$id] = $service;
            return $this;
        }

        public function get(string $id): mixed
        {
            return $this->services[$id] ?? null;
        }

        public function has(string $id): bool
        {
            return array_key_exists($id, $this->services);
        }
    }

    interface ServiceProviderInterface
    {
        public function register(Container $container): void;
    }
}

namespace Joomla\CMS\Application {
    use Joomla\CMS\Document\Document;
    use Joomla\CMS\Document\HtmlDocument;
    use Joomla\CMS\Language\Language;
    use Joomla\Input\Input;
    use Joomla\Session\MemorySession;
    use Joomla\Session\SessionInterface;

    class FakeApplication
    {
        public Input $input;

        public MemorySession $session;

        public Document $document;

        public ?Language $language;

        public string $client = 'site';

        /** @var array<int, array{msg: string, type: string}> */
        public array $messages = [];

        public function __construct()
        {
            $this->input = new Input([], new Input([]));
            $this->session = new MemorySession();
            $this->document = new HtmlDocument();
            $this->language = new Language('pl-PL');
        }

        public function getInput(): Input
        {
            return $this->input;
        }

        public function getSession(): SessionInterface
        {
            return $this->session;
        }

        public function getDocument(): Document
        {
            return $this->document;
        }

        public function getLanguage(): ?Language
        {
            return $this->language;
        }

        public function isClient(string $identifier): bool
        {
            return $this->client === $identifier;
        }

        public function enqueueMessage(string $msg, string $type = 'message'): void
        {
            $this->messages[] = ['msg' => $msg, 'type' => $type];
        }
    }
}

namespace Joomla\CMS {
    use Joomla\CMS\Application\FakeApplication;
    use Joomla\DI\Container;

    class Factory
    {
        public static FakeApplication $app;

        public static Container $container;

        public static function getApplication(): FakeApplication
        {
            return self::$app;
        }

        public static function getContainer(): Container
        {
            return self::$container;
        }
    }
}

namespace {
    /** Languages shipped in src/language and declared in the manifest. */
    const PARCELLOCKER_LANGUAGES = ['en-GB', 'cs-CZ', 'de-DE', 'es-ES', 'fr-FR', 'it-IT', 'nl-NL', 'pl-PL', 'pt-PT', 'sk-SK'];

    error_reporting(E_ALL);
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    use Joomla\CMS\Application\FakeApplication;
    use Joomla\CMS\Document\HtmlDocument;
    use Joomla\CMS\Document\JsonDocument;
    use Joomla\CMS\Factory;
    use Joomla\CMS\Language\Language;
    use Joomla\Database\DatabaseInterface;
    use Joomla\Database\FakeDatabase;
    use Joomla\DI\Container;
    use Joomla\Input\Input;

    define('_JEXEC', 1);
    define('JPATH_VM_PLUGINS', __DIR__);
    define('JPATH_VM_ADMINISTRATOR', __DIR__);
    define('VMPATH_PLUGINLIBS', __DIR__);

    class VirtueMartCart
    {
        public int|string $virtuemart_shipmentmethod_id = 0;
        public int|string|false $virtuemart_order_id = false;
        public bool $automaticSelectedShipment = false;
        public int|string $vendorId = 1;
        public ?array $cartPrices = ['salesPrice' => 0.0];
        public array|false $products = [];
        public array|int $ST = 0;
        public array|int $BT = ['virtuemart_country_id' => 170];
        public bool $STsameAsBT = true;
        public bool $_redirect_disabled = false;

        /**
         * @return array<string, mixed>|int
         */
        public function getST(): array|int
        {
            if ($this->STsameAsBT || empty($this->ST)) {
                return $this->BT;
            }
            return $this->ST;
        }
    }

    class vmJsApi
    {
        /** @var array<string, string> */
        public static array $scripts = [];

        public static function addJScript(string $name, string $script = '', bool $defer = true, bool $async = false, bool $inline = false, string $ver = ''): void
        {
            self::$scripts[$name] = $script;
        }
    }

    class vmText
    {
        /** @var array<string, string> */
        public static array $strings = [];

        public static function _(string $string): string
        {
            return self::$strings[$string] ?? $string;
        }

        public static function sprintf(string $string, mixed ...$args): string
        {
            $fmt = self::$strings[$string] ?? $string;
            return sprintf($fmt, ...$args);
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
            return number_format((float) $price, 2, '.', '') . ' PLN';
        }
    }

    class ShopFunctions
    {
        /** @var array<int|string, array<string, mixed>|false> */
        public static array $taxes = [];

        public static function getTaxByID(int|string|null $id): array|false
        {
            if ($id === null) {
                return false;
            }
            return self::$taxes[$id] ?? false;
        }

        public static function renderWeightUnit(?string $unit): string
        {
            return (string) $unit;
        }

        public static function convertWeightUnit(float|int|string|null $value, ?string $from, ?string $to): float
        {
            $num = (float) str_replace(',', '.', (string) ($value ?? 0));
            $fromUom = strtoupper(trim((string) ($from ?? '')));
            $toUom = strtoupper(trim((string) ($to ?? '')));
            if ($fromUom === '' || $toUom === '' || $fromUom === $toUom) {
                return $num;
            }
            $grams = match ($fromUom) {
                'KG'    => $num * 1000.0,
                'MG'    => $num / 1000.0,
                'LB'    => $num * 453.59237,
                'OZ'    => $num * 28.3495,
                default => $num,
            };
            return match ($toUom) {
                'KG'    => $grams / 1000.0,
                'MG'    => $grams * 1000.0,
                'LB'    => $grams / 453.59237,
                'OZ'    => $grams / 28.3495,
                default => $grams,
            };
        }
    }

    class TestTracker
    {
        /** @var array<int, string> */
        public static array $warnings = [];

        /** @var array<int, string> */
        public static array $errors = [];

        /** @var array<int, string> */
        public static array $debugs = [];
    }

    function vmdebug(string $debugdescr, mixed $debugvalues = ''): void
    {
        TestTracker::$debugs[] = $debugdescr;
    }

    function vmWarn(string $message, string $title = ''): void
    {
        TestTracker::$warnings[] = $message;
    }

    function vmError(string $message, string $title = ''): void
    {
        TestTracker::$errors[] = $message;
    }

    class vmPSPlugin
    {
        protected bool $_loggable = false;
        protected string $_tablepkey = 'id';
        protected string $_tableId = 'id';
        protected string $_tablename = '#__virtuemart_shipment_plg_parcellocker';
        protected string $_configTableFieldName = 'shipment_params';
        protected string $_idName = 'virtuemart_shipmentmethod_id';
        protected string $_psType = 'shipment';
        protected string $_type = 'vmshipment';
        protected array $tableFields = [];
        protected array $methods = [];
        protected ?\stdClass $_currentMethod = null;

        /** @var array<int, string> */
        public array $_toConvert = [];

        /** @var array<int|string, float> */
        public array $currencyRates = [];

        /** @var array<int, \stdClass> */
        public array $pluginMethods = [];

        /** @var array<int, array<string, mixed>> */
        public array $storedData = [];

        /**
         * Queue of per-call store behaviors:
         * - 'ok': normal store with auto-increment id
         * - 'id_zero': returns $values with ['id' => 0] (VmTable::store() caught SQL exception)
         * - 'id_unset': returns $values with 'id' unset (VmTable::check() failed)
         * - 'false': returns false
         *
         * @var array<int, string>
         */
        public array $storeBehaviorQueue = [];

        /** @var array<int, \stdClass|false> */
        public array $orderDataCache = [];

        public float $mockOrderWeight = 1.5;

        public string $lastWeightUnit = '';

        public string $mockPrintHtml = '';

        public bool $mockOnSelectCheckReturn = true;

        public bool $mockSetOnTableReturn = true;

        /** @var array<int, int>|null */
        public ?array $mockAutomaticSelectedReturn = null;

        public string $selectedElementName = 'parcellocker';

        public function __construct(&$subject, $config)
        {
        }

        protected function getVarsToPush(): array
        {
            return ['inpost_token' => ['', 'char']];
        }

        protected function addVarsToPushCore(array &$varsToPush, int $type = 0): void
        {
            $varsToPush['weight_start'] = ['', 'float'];
        }

        protected function setConfigParameterable(string $fieldName, array $varsToPush): void
        {
        }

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
            if ($this->_toConvert !== [] && !isset($method->converted)) {
                $currencyId = $method->currency_id ?? 0;
                $rate = $this->currencyRates[$currencyId] ?? 1.0;

                foreach ($this->_toConvert as $field) {
                    if (!empty($method->{$field})) {
                        $method->{$field} = (float) $method->{$field} * $rate;
                    } else {
                        $method->{$field} = 0.0;
                    }
                }

                $method->converted = 1;
            }
        }

        protected function createTableSQL(string $tableComment, array|false $tableFields = false): string
        {
            return 'CREATE TABLE IF NOT EXISTS `' . $this->_tablename . '` (' . $tableComment . ')';
        }

        protected function getVmPluginMethod(int|string $method_id, bool $cache = true): \stdClass|false
        {
            return $this->pluginMethods[(int) $method_id] ?? false;
        }

        protected function selectedThisElement(string $element): bool
        {
            return $element === $this->selectedElementName;
        }

        protected function selectedThisByMethodId(int|string $id): bool
        {
            $m = $this->pluginMethods[(int) $id] ?? null;
            return $m !== null && ($m->shipment_element ?? '') === $this->selectedElementName;
        }

        protected function selectedThis(string $psType, string $name, int|string $id): bool
        {
            return $psType === $this->_psType && $name === $this->selectedElementName;
        }

        protected function getOrderWeight(VirtueMartCart $cart, string $to_weight_unit): float
        {
            $this->lastWeightUnit = $to_weight_unit;
            return $this->mockOrderWeight;
        }

        protected function storePSPluginInternalData(array &$values, string|int $primaryKey = 0, bool $preload = false): array|int|false
        {
            $behavior = $this->storeBehaviorQueue !== [] ? array_shift($this->storeBehaviorQueue) : 'ok';

            if ($behavior === 'id_zero') {
                $values[$this->_tablepkey] = 0;
                return $values;
            }

            if ($behavior === 'id_unset') {
                unset($values[$this->_tablepkey]);
                return $values;
            }

            if ($behavior === 'false') {
                return false;
            }

            // Like VmTable::check()/store() in VirtueMart 4.8.10: a primary key that matches a stored row turns
            // the store into an UPDATE of that row. Without $preload the fresh plugin table object starts with
            // every table field set to 0 (vmPlugin::createPluginTableObject()), so fields missing from $values
            // are reset; with $preload the existing row is loaded first and only the given fields change.
            $requestedId = (int) ($values[$this->_tablepkey] ?? 0);

            if ($requestedId > 0) {
                foreach ($this->storedData as $index => $row) {
                    if ((int) ($row[$this->_tablepkey] ?? 0) === $requestedId) {
                        $base = $preload ? $row : array_fill_keys($this->tableFields, 0);
                        $this->storedData[$index] = array_merge($base, $values);

                        return $values;
                    }
                }

                $this->storedData[] = $values;

                return $values;
            }

            $id = count($this->storedData) + 1;
            $values[$this->_tablepkey] = $id;
            $this->storedData[] = $values;

            return $values;
        }

        /**
         * Mirrors vmPSPlugin::getDataByOrderId() in VirtueMart 4.8.10: hits are cached per request (and stay stale
         * after a later update), a miss is cached as false but queried again because the cache check uses empty().
         * The "query" returns the newest stored row of the order (ORDER BY id DESC LIMIT 1) and falls back to
         * FakeDatabase::$nextRow, which tests use to simulate rows that exist in the database.
         */
        protected function getDataByOrderId(int|string $virtuemart_order_id): \stdClass|false
        {
            $id = (int) $virtuemart_order_id;
            if (!empty($this->orderDataCache[$id])) {
                return $this->orderDataCache[$id];
            }

            $row = false;
            $newestId = 0;

            foreach ($this->storedData as $stored) {
                $storedId = (int) ($stored[$this->_tablepkey] ?? 0);

                if ((int) ($stored['virtuemart_order_id'] ?? 0) === $id && $storedId > $newestId) {
                    $row = (object) $stored;
                    $newestId = $storedId;
                }
            }

            if ($row === false) {
                $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
                $row = ($db instanceof \Joomla\Database\FakeDatabase && $db->nextRow instanceof \stdClass)
                    ? $db->nextRow
                    : false;
            }

            $this->orderDataCache[$id] = $row;
            return $row;
        }

        protected function onShowOrderFE(int|string $virtuemart_order_id, int|string $virtuemart_shipmentmethod_id, string &$shipment_name): void
        {
            if ($shipment_name === '') {
                $shipment_name = '<span class="vmshipment_name">InPost Paczkomat</span>';
            }
        }

        protected function onShowOrderPrint(string $order_number, int|string $method_id): ?string
        {
            return $this->mockPrintHtml;
        }

        protected function getHtmlHeaderBE(): string
        {
            return '<tr><th colspan="2">Shipment</th></tr>';
        }

        protected function getHtmlRowBE(string $key, mixed $value): string
        {
            return '<tr><td class="key">' . htmlspecialchars(vmText::_($key), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td><td>' . (string) $value . '</td></tr>';
        }

        protected function displayLogos(array|string $logo_list): string
        {
            return '<img src="logo.png" alt="logo">';
        }

        protected function OnSelectCheck(VirtueMartCart &$cart): bool
        {
            return $this->mockOnSelectCheckReturn;
        }

        protected function onCheckAutomaticSelected(VirtueMartCart $cart, array $cart_prices = [], int &$shipCounter = 0): ?array
        {
            return $this->mockAutomaticSelectedReturn;
        }

        protected function displayListFE(VirtueMartCart $cart, int $selected = 0, array &$htmlIn = []): bool
        {
            return true;
        }

        protected function onSelectedCalculatePrice(VirtueMartCart $cart, array &$cart_prices, string &$cart_prices_name): ?bool
        {
            return true;
        }

        protected function onStoreInstallPluginTable(int|string $jplugin_id, string $name = ''): mixed
        {
            return true;
        }

        protected function declarePluginParams(string $psType, array &$data): bool
        {
            return true;
        }

        protected function setOnTablePluginParams(string $name, int|string $id, \stdClass &$table): bool
        {
            return $this->mockSetOnTableReturn;
        }
    }

    require_once dirname(__DIR__) . '/src/parcellocker.php';

    // Helper subclass to expose protected methods for unit testing
    class TestableParcellocker extends plgVmShipmentParcellocker
    {
        public function exposeCheckConditions(VirtueMartCart $cart, \stdClass $method, array $cartPrices): bool
        {
            return $this->checkConditions($cart, $method, $cartPrices);
        }

        public function exposeGetOrderShipmentHtml(int $orderId): string
        {
            return $this->getOrderShipmentHtml($orderId);
        }

        public function exposeGetOrderShipmentRecord(int $orderId): ?\stdClass
        {
            $ref = new \ReflectionMethod(plgVmShipmentParcellocker::class, 'getOrderShipmentRecord');
            return $ref->invoke($this, $orderId);
        }
    }

    $failures = [];
    $passes = 0;

    $assertTrue = static function (bool $condition, string $label) use (&$failures, &$passes): void {
        if ($condition) {
            $passes++;
        } else {
            $failures[] = "FAIL: {$label}";
        }
    };

    $assertSame = static function (mixed $expected, mixed $actual, string $label) use (&$failures, &$passes): void {
        if ($expected === $actual) {
            $passes++;
        } else {
            $failures[] = sprintf(
                'FAIL: %s (expected %s, got %s)',
                $label,
                var_export($expected, true),
                var_export($actual, true)
            );
        }
    };

    $fakeDb = new FakeDatabase();
    $resetEnv = static function () use (&$fakeDb): array {
        $app = new FakeApplication();
        Factory::$app = $app;
        $container = new Container();
        $fakeDb = new FakeDatabase();
        $container->set(DatabaseInterface::class, $fakeDb);
        Factory::$container = $container;
        TestTracker::$warnings = [];
        TestTracker::$errors = [];
        TestTracker::$debugs = [];
        ShopFunctions::$taxes = [];
        vmJsApi::$scripts = [];
        (new \ReflectionProperty(plgVmShipmentParcellocker::class, 'frontendAssetsLoaded'))->setValue(null, false);
        (new \ReflectionProperty(plgVmShipmentParcellocker::class, 'adminAssetsLoaded'))->setValue(null, false);

        $subject = new stdClass();
        $plugin = new TestableParcellocker($subject, ['name' => 'parcellocker', 'type' => 'vmshipment']);
        $method1 = (object) [
            'virtuemart_shipmentmethod_id' => 10,
            'shipment_element'             => 'parcellocker',
            'shipment_name'                => 'InPost Paczkomat',
            'shipment_desc'                => '',
            'shipment_logos'               => '',
            'countries'                    => [170],
            'categories'                   => [],
            'blocking_categories'          => [],
            'weight_start'                 => '0',
            'weight_stop'                  => '25',
            'weight_unit'                  => 'KG',
            'nbproducts_start'             => '',
            'nbproducts_stop'              => '',
            'orderamount_start'            => '',
            'orderamount_stop'             => '',
            'cost'                         => '12,50',
            'package_fee'                  => '2,50',
            'tax_id'                       => 1,
            'free_shipment'                => '200,00',
            'inpost_token'                 => 'test-token-123',
        ];
        $method2 = (object) [
            'virtuemart_shipmentmethod_id' => 11,
            'shipment_element'             => 'parcellocker',
            'shipment_name'                => 'InPost Express',
            'shipment_desc'                => '',
            'shipment_logos'               => '',
            'countries'                    => [],
            'categories'                   => [],
            'blocking_categories'          => [],
            'weight_start'                 => '',
            'weight_stop'                  => '',
            'weight_unit'                  => '',
            'nbproducts_start'             => '',
            'nbproducts_stop'              => '',
            'orderamount_start'            => '',
            'orderamount_stop'             => '',
            'cost'                         => '15',
            'package_fee'                  => '0',
            'tax_id'                       => -1,
            'free_shipment'                => '',
            'inpost_token'                 => '',
        ];
        $foreignMethod = (object) [
            'virtuemart_shipmentmethod_id' => 99,
            'shipment_element'             => 'weight_countries',
            'shipment_name'                => 'Courier',
        ];
        $plugin->pluginMethods = [10 => $method1, 11 => $method2, 99 => $foreignMethod];

        return [$plugin, $app, $fakeDb, $method1, $method2];
    };

    // Load English strings into vmText for realistic rendering tests
    $enIni = parse_ini_file(dirname(__DIR__) . '/src/language/en-GB/en-GB.plg_vmshipment_parcellocker.ini', false, INI_SCANNER_RAW);
    if (is_array($enIni)) {
        vmText::$strings = $enIni;
    }

    // 1. Table schema & create SQL
    [$plugin] = $resetEnv();
    $fields = $plugin->getTableSQLFields();
    $assertSame("varchar(50) NOT NULL DEFAULT ''", $fields['locker_code'] ?? null, 'Schema defines locker_code varchar(50) NOT NULL DEFAULT \'\'');
    $assertSame("varchar(300) NOT NULL DEFAULT ''", $fields['locker_address'] ?? null, 'Schema defines locker_address varchar(300) NOT NULL DEFAULT \'\'');
    $assertSame('decimal(15,4)', $fields['order_weight'] ?? null, 'Schema defines order_weight decimal(15,4) so MG does not overflow at >= 1 kg');
    $sql = $plugin->getVmPluginCreateTableSQL();
    $assertTrue(str_contains($sql, 'CREATE TABLE IF NOT EXISTS'), 'getVmPluginCreateTableSQL returns SQL statement');

    // 2. checkConditions: countries, weight, nbproducts, orderamount, categories & non-array categories
    [$plugin, $app, , $method1] = $resetEnv();
    $cart = new VirtueMartCart();
    $cart->cartPrices = ['salesPrice' => 100.0];
    $cart->products = [
        (object) ['quantity' => 2, 'categories' => [5]],
        (object) ['quantity' => 1, 'categories' => 'not-an-array'],
    ];
    $method1->categories = [5];
    $method1->blocking_categories = [99];
    $method1->nbproducts_start = 1;
    $method1->nbproducts_stop = 5;
    $method1->orderamount_start = '50';
    $method1->orderamount_stop = '500';
    $assertTrue($plugin->exposeCheckConditions($cart, $method1, $cart->cartPrices), 'checkConditions passes with valid cart and non-array category on one product');

    // Blocking category triggers rejection
    $cart->products[0]->categories = [5, 99];
    $assertSame(false, $plugin->exposeCheckConditions($cart, $method1, $cart->cartPrices), 'checkConditions fails on blocking category');

    // Wrong country triggers rejection
    $cart->products[0]->categories = [5];
    $cart->BT = ['virtuemart_country_id' => 999];
    $assertSame(false, $plugin->exposeCheckConditions($cart, $method1, $cart->cartPrices), 'checkConditions fails on non-matching country');

    // Empty multi-select entries [""] must not block, ST overrides BT when STsameAsBT=false
    $cart->BT = ['virtuemart_country_id' => 170];
    $cart->ST = ['virtuemart_country_id' => 999];
    $cart->STsameAsBT = true;
    $assertTrue($plugin->exposeCheckConditions($cart, $method1, $cart->cartPrices), 'checkConditions uses BT when STsameAsBT=true even with stale ST');
    $cart->STsameAsBT = false;
    $assertSame(false, $plugin->exposeCheckConditions($cart, $method1, $cart->cartPrices), 'checkConditions uses ST country when STsameAsBT=false');
    $cart->STsameAsBT = true;
    $cart->ST = 0;

    $methodBlankMulti = clone $method1;
    $methodBlankMulti->countries = [''];
    $methodBlankMulti->categories = [''];
    $methodBlankMulti->blocking_categories = [''];
    $cart->BT = ['virtuemart_country_id' => 999];
    $assertTrue($plugin->exposeCheckConditions($cart, $methodBlankMulti, $cart->cartPrices), 'checkConditions ignores empty [""] entries in countries/categories');
    $cart->BT = ['virtuemart_country_id' => 170];

    // Missing allowed category triggers rejection
    $cart->products[0]->categories = [12];
    $assertSame(false, $plugin->exposeCheckConditions($cart, $method1, $cart->cartPrices), 'checkConditions fails when no product has allowed category');
    $cart->products[0]->categories = [5];

    // Weight bounds, open upper bound weight_stop=0, and weight_unit forwarding
    $methodWeight = clone $method1;
    $methodWeight->weight_start = '1';
    $methodWeight->weight_stop = '5';
    $methodWeight->weight_unit = 'G';
    $plugin->mockOrderWeight = 0.5;
    $assertSame(false, $plugin->exposeCheckConditions($cart, $methodWeight, $cart->cartPrices), 'checkConditions fails below weight_start');
    $assertSame('G', $plugin->lastWeightUnit, 'checkConditions forwards weight_unit to getOrderWeight');
    $plugin->mockOrderWeight = 6.0;
    $assertSame(false, $plugin->exposeCheckConditions($cart, $methodWeight, $cart->cartPrices), 'checkConditions fails above weight_stop');
    $methodWeight->weight_stop = '0';
    $assertTrue($plugin->exposeCheckConditions($cart, $methodWeight, $cart->cartPrices), 'checkConditions allows weight above weight_start when weight_stop=0');
    $plugin->mockOrderWeight = 0.5;
    $assertSame(false, $plugin->exposeCheckConditions($cart, $methodWeight, $cart->cartPrices), 'checkConditions rejects below weight_start even when weight_stop=0');
    $plugin->mockOrderWeight = 1.5;

    // Real product_weight conversion bypasses VM single-unit cache bug (200 G in G vs KG)
    $cartRealWeight = new VirtueMartCart();
    $cartRealWeight->cartPrices = ['salesPrice' => 100.0];
    $cartRealWeight->products = [
        (object) [
            'quantity'           => 1,
            'product_weight'     => '200.0000',
            'product_weight_uom' => 'G',
            'categories'         => [5],
        ],
    ];
    $plugin->mockOrderWeight = 999.0; // Simulated stale KG/arbitrary cache must NOT override real unit calculation
    $methodGrams = clone $method1;
    $methodGrams->weight_unit = 'G';
    $methodGrams->weight_start = '150';
    $methodGrams->weight_stop = '250';
    $assertTrue($plugin->exposeCheckConditions($cartRealWeight, $methodGrams, $cartRealWeight->cartPrices), 'checkConditions computes 200 G in G ignoring stale cache');
    $methodGrams->weight_start = '300';
    $methodGrams->weight_stop = '500';
    $assertSame(false, $plugin->exposeCheckConditions($cartRealWeight, $methodGrams, $cartRealWeight->cartPrices), 'checkConditions rejects 200 G when G weight_start is 300');
    $methodKgs = clone $method1;
    $methodKgs->weight_unit = 'KG';
    $methodKgs->weight_start = '0.1';
    $methodKgs->weight_stop = '0.5';
    $assertTrue($plugin->exposeCheckConditions($cartRealWeight, $methodKgs, $cartRealWeight->cartPrices), 'checkConditions converts 200 G to 0.2 KG');
    $methodKgs->weight_start = '0.5';
    $methodKgs->weight_stop = '25';
    $assertSame(false, $plugin->exposeCheckConditions($cartRealWeight, $methodKgs, $cartRealWeight->cartPrices), 'checkConditions rejects 0.2 KG when KG weight_start is 0.5');

    // plgVmConfirmedOrder also stores order_weight in the configured unit (200.0 G)
    $method1->weight_unit = 'G';
    $app->session->set('plgVmShipmentParcellocker.locker_code', 'GDA01M');
    $orderWeightTest = [
        'details' => [
            'BT' => (object) [
                'virtuemart_order_id'          => 77,
                'order_number'                 => 'ORD-77',
                'virtuemart_shipmentmethod_id' => 10,
            ],
        ],
    ];
    $plugin->plgVmConfirmedOrder($cartRealWeight, $orderWeightTest);
    $storedWeightRow = $plugin->storedData[0] ?? [];
    $assertSame(200.0, $storedWeightRow['order_weight'] ?? null, 'plgVmConfirmedOrder stores converted 200.0 order_weight in G');
    $assertSame('G', $storedWeightRow['shipment_weight_unit'] ?? null, 'plgVmConfirmedOrder stores shipment_weight_unit G');
    $plugin->mockOrderWeight = 1.5;

    // Product count bounds (quantity sum is 3)
    $methodQty = clone $method1;
    $methodQty->nbproducts_start = 4;
    $methodQty->nbproducts_stop = 10;
    $assertSame(false, $plugin->exposeCheckConditions($cart, $methodQty, $cart->cartPrices), 'checkConditions fails below nbproducts_start');
    $methodQty->nbproducts_start = 1;
    $methodQty->nbproducts_stop = 2;
    $assertSame(false, $plugin->exposeCheckConditions($cart, $methodQty, $cart->cartPrices), 'checkConditions fails above nbproducts_stop');
    $methodQty->nbproducts_stop = 0;
    $assertTrue($plugin->exposeCheckConditions($cart, $methodQty, $cart->cartPrices), 'checkConditions allows quantity >= nbproducts_start when nbproducts_stop=0');

    // L8a: Zero-quantity cart fails when nbproducts_start or nbproducts_stop is configured
    $cartZeroQty = clone $cart;
    $cartZeroQty->products = [];
    $methodZeroQty = clone $method1;
    $methodZeroQty->nbproducts_start = 1;
    $methodZeroQty->nbproducts_stop = 5;
    $assertSame(false, $plugin->exposeCheckConditions($cartZeroQty, $methodZeroQty, $cartZeroQty->cartPrices), 'L8a: Empty products cart fails when nbproducts bounds are configured');
    $cartZeroItems = clone $cart;
    $cartZeroItems->products = [(object) ['quantity' => 0, 'categories' => [5]]];
    $assertSame(false, $plugin->exposeCheckConditions($cartZeroItems, $methodZeroQty, $cartZeroItems->cartPrices), 'L8a: Zero total quantity fails when nbproducts bounds are configured');

    // Order amount bounds (salesPrice is 100.0)
    $methodAmt = clone $method1;
    $methodAmt->orderamount_start = '150';
    $methodAmt->orderamount_stop = '500';
    $assertSame(false, $plugin->exposeCheckConditions($cart, $methodAmt, $cart->cartPrices), 'checkConditions fails below orderamount_start');
    $methodAmt->orderamount_start = '10';
    $methodAmt->orderamount_stop = '50';
    $assertSame(false, $plugin->exposeCheckConditions($cart, $methodAmt, $cart->cartPrices), 'checkConditions fails above orderamount_stop');
    $methodAmt->orderamount_stop = '0';
    $assertTrue($plugin->exposeCheckConditions($cart, $methodAmt, $cart->cartPrices), 'checkConditions allows salesPrice >= orderamount_start when orderamount_stop=0');

    // L8a: Zero-amount cart fails when orderamount_start > 0
    $methodZeroAmt = clone $method1;
    $methodZeroAmt->orderamount_start = '10';
    $methodZeroAmt->orderamount_stop = '500';
    $assertSame(false, $plugin->exposeCheckConditions($cart, $methodZeroAmt, ['salesPrice' => 0.0]), 'L8a: Zero-amount cart fails when orderamount_start > 0');

    // M3: Currency conversion of all 5 money fields in checkConditions, getCosts, and plgVmConfirmedOrder
    [$pluginCurr, $appCurr, , $methodCurr] = $resetEnv();
    $assertSame(
        ['orderamount_start', 'orderamount_stop', 'cost', 'package_fee', 'free_shipment'],
        $pluginCurr->_toConvert,
        'M3: Constructor registers all 5 money fields via setConvertable()'
    );
    $pluginCurr->currencyRates[47] = 4.0; // e.g. 1 EUR = 4 PLN
    $methodCurr->currency_id = 47;
    $methodCurr->orderamount_start = '50,00'; // 200 PLN
    $methodCurr->orderamount_stop = '250,00'; // 1000 PLN
    $methodCurr->cost = '5,00';               // 20 PLN
    $methodCurr->package_fee = '1,25';        // 5 PLN
    $methodCurr->free_shipment = '100,00';    // 400 PLN
    $cartCurr = new VirtueMartCart();
    $cartCurr->products = [(object) ['quantity' => 1, 'categories' => [5]]];
    $assertSame(false, $pluginCurr->exposeCheckConditions($cartCurr, clone $methodCurr, ['salesPrice' => 150.0]), 'M3: checkConditions converts orderamount_start (50 EUR -> 200 PLN) and rejects 150 PLN cart');
    $assertTrue($pluginCurr->exposeCheckConditions($cartCurr, clone $methodCurr, ['salesPrice' => 250.0]), 'M3: checkConditions accepts 250 PLN cart within converted [200, 1000] PLN range');
    $assertSame(25.0, $pluginCurr->getCosts($cartCurr, clone $methodCurr, ['salesPrice' => 250.0]), 'M3: getCosts converts cost (20 PLN) + package_fee (5 PLN) = 25 PLN');
    $assertSame(0.0, $pluginCurr->getCosts($cartCurr, clone $methodCurr, ['salesPrice' => 400.0]), 'M3: getCosts applies converted free_shipment threshold (100 EUR -> 400 PLN)');
    $cartCurr->cartPrices = ['salesPrice' => 250.0];
    $appCurr->session->set('plgVmShipmentParcellocker.locker_code', 'WAW01N');
    $orderCurr = [
        'details' => [
            'BT' => (object) [
                'virtuemart_order_id'          => 701,
                'order_number'                 => 'ORD-701',
                'virtuemart_shipmentmethod_id' => 10,
            ],
        ],
    ];
    $pluginCurr->pluginMethods[10] = clone $methodCurr;
    $pluginCurr->plgVmConfirmedOrder($cartCurr, $orderCurr);
    $storedCurr = $pluginCurr->storedData[0] ?? [];
    $assertSame(20.0, $storedCurr['shipment_cost'] ?? null, 'M3: plgVmConfirmedOrder stores converted shipment_cost (20.0 PLN)');
    $assertSame(5.0, $storedCurr['shipment_package_fee'] ?? null, 'M3: plgVmConfirmedOrder stores converted shipment_package_fee (5.0 PLN)');

    // 2b. Multi-method POST isolation + sanitization + whitespace + clear + preservation
    [$plugin, $app, , $method1, $method2] = $resetEnv();
    $cart = new VirtueMartCart();
    $cart->virtuemart_shipmentmethod_id = 10;
    $app->input->post->setData([
        'virtuemart_shipmentmethod_id' => '10',
        'parcellocker_10'                => "  <b>WAW01N</b>\x07\n  ",
        'parcellocker_addr_10'           => "  Warszawa,\tMarszalkowska <script>1</script>  ",
        'parcellocker_11'                => 'KRA99Z',
    ]);
    $plugin->exposeCheckConditions($cart, $method2, []); // Checking method 2 must NOT overwrite with KRA99Z
    $assertSame('', $app->session->get('plgVmShipmentParcellocker.locker_code', ''), 'Non-selected method checkConditions ignores POST');
    $plugin->exposeCheckConditions($cart, $method1, []);
    $assertSame('WAW01N', $app->session->get('plgVmShipmentParcellocker.locker_code', ''), 'Selected method checkConditions strips HTML/control chars and trims');
    $assertSame('Warszawa, Marszalkowska 1', $app->session->get('plgVmShipmentParcellocker.locker_address', ''), 'Selected method checkConditions sanitizes address');

    // Preserve session when POST field is absent (e.g., confirm step)
    $app->input->post->setData(['task' => 'confirm']);
    $plugin->exposeCheckConditions($cart, $method1, []);
    $assertSame('WAW01N', $app->session->get('plgVmShipmentParcellocker.locker_code', ''), 'Absent POST field preserves existing session locker');

    // Whitespace-only POST clears existing session locker while unrelated session keys survive
    $app->session->set('user', 'logged-in-customer');
    $app->session->set('vmcart', '{"items":[1]}');
    $app->input->post->setData(['parcellocker_10' => "   \t\n  "]);
    $plugin->exposeCheckConditions($cart, $method1, []);
    $assertSame('', $app->session->get('plgVmShipmentParcellocker.locker_code', ''), 'Whitespace-only POST clears session locker');
    $assertSame('', $app->session->get('plgVmShipmentParcellocker.locker_address', ''), 'Whitespace-only POST clears session address');
    $assertSame('logged-in-customer', $app->session->get('user'), 'Unrelated session key user survives empty locker POST remove()');
    $assertSame('{"items":[1]}', $app->session->get('vmcart'), 'Unrelated session key vmcart survives empty locker POST remove()');

    // 50 / 300 char length truncation
    $app->input->post->setData([
        'parcellocker_10'      => str_repeat('Ą', 70),
        'parcellocker_addr_10' => str_repeat('Ż', 350),
    ]);
    $plugin->exposeCheckConditions($cart, $method1, []);
    $assertSame(50, mb_strlen((string) $app->session->get('plgVmShipmentParcellocker.locker_code', ''), 'UTF-8'), 'Locker code truncated to 50 UTF-8 chars');
    $assertSame(300, mb_strlen((string) $app->session->get('plgVmShipmentParcellocker.locker_address', ''), 'UTF-8'), 'Locker address truncated to 300 UTF-8 chars');

    // 3. getCosts: comma floats without prior convert() and free shipping
    [$plugin, , , $method1] = $resetEnv();
    $cart = new VirtueMartCart();
    $assertSame(15.0, $plugin->getCosts($cart, $method1, ['salesPrice' => 100.0]), 'getCosts parses comma-formatted cost + fee without convert()');
    $assertSame(0.0, $plugin->getCosts($cart, $method1, ['salesPrice' => 200.0]), 'getCosts returns 0.0 when salesPrice reaches free_shipment');

    // 4. plgVmOnSelectCheckShipment
    [$plugin, $app] = $resetEnv();
    $cart = new VirtueMartCart();
    $cart->virtuemart_shipmentmethod_id = 10;
    $app->input->post->setData([
        'virtuemart_shipmentmethod_id' => 10,
        'parcellocker_10'                => 'GDA02M',
        'parcellocker_addr_10'           => 'Gdansk, Dluga 1',
    ]);
    $assertTrue((bool) $plugin->plgVmOnSelectCheckShipment($cart), 'plgVmOnSelectCheckShipment returns OnSelectCheck result');
    $assertSame('GDA02M', $app->session->get('plgVmShipmentParcellocker.locker_code', ''), 'plgVmOnSelectCheckShipment stores locker code');

    // 5. plgVmOnCheckoutCheckDataShipment
    [$plugin, $app, , $method1] = $resetEnv();
    $cart = new VirtueMartCart();
    $cart->virtuemart_shipmentmethod_id = 0;
    $assertSame(null, $plugin->plgVmOnCheckoutCheckDataShipment($cart), 'Empty shipment method returns null (does not block virtual carts)');

    $cart->virtuemart_shipmentmethod_id = 99;
    $assertSame(null, $plugin->plgVmOnCheckoutCheckDataShipment($cart), 'Foreign shipment method returns null');

    $cart->virtuemart_shipmentmethod_id = 10;
    $assertSame(false, $plugin->plgVmOnCheckoutCheckDataShipment($cart), 'Missing locker returns false');
    $assertSame([], TestTracker::$warnings, 'Missing locker does not emit vmWarn on plain cart display');

    $app->input->setData(['checkout' => '1']);
    $assertSame(false, $plugin->plgVmOnCheckoutCheckDataShipment($cart), 'Missing locker returns false on checkout submit');
    $assertSame(['VMSHIPMENT_PARCELLOCKER_ERROR_NO_LOCKER'], TestTracker::$warnings, 'Missing locker emits vmWarn on checkout submit');
    $assertSame(false, $cart->_redirect_disabled, 'Non-AJAX checkout keeps VirtueMart redirect enabled');

    $app->input->setData(['checkout' => '1', 'tmpl' => 'component']);
    $assertSame(false, $plugin->plgVmOnCheckoutCheckDataShipment($cart), 'AJAX missing locker returns false on checkout submit');
    $assertSame(true, $cart->_redirect_disabled, 'AJAX checkout disables redirect to avoid stuck preloader');
    $ajaxErrHtml = $plugin->getPluginHtml($method1, 10, 12.5);
    $assertTrue(
        str_contains($ajaxErrHtml, 'parcellocker-error')
        && str_contains($ajaxErrHtml, vmText::_('VMSHIPMENT_PARCELLOCKER_ERROR_NO_LOCKER')),
        'AJAX missing locker renders inline warning inside #cart-view'
    );

    $app->session->set('plgVmShipmentParcellocker.locker_code', 'WAW01N');
    $assertSame(true, $plugin->plgVmOnCheckoutCheckDataShipment($cart), 'Present locker returns true');
    $clearedErrHtml = $plugin->getPluginHtml($method1, 10, 12.5);
    $assertTrue(!str_contains($clearedErrHtml, 'parcellocker-error'), 'Inline warning clears once locker is present');

    // 6. plgVmConfirmedOrder: clean name, free shipping 0 cost, default KG weight unit, deferred session clearing (H2 & L9)
    [$plugin, $app, , $method1, $method2] = $resetEnv();
    $cart = new VirtueMartCart();
    $cart->cartPrices = ['salesPrice' => 250.0];
    $app->session->set('user', 'customer-42');
    $app->session->set('vmcart', 'cart-payload');
    // Simulate a value written by the legacy 3-arg shim layout in Registry storage
    $app->session->store['plgVmShipmentParcellocker']['locker_code'] = '<b>WAW01N</b>';
    $app->session->store['plgVmShipmentParcellocker']['locker_address'] = "Warszawa\nZłota 1";
    $order = [
        'details' => [
            'BT' => (object) [
                'virtuemart_order_id'          => 42,
                'order_number'                 => 'ORD-42',
                'virtuemart_shipmentmethod_id' => 10,
            ],
        ],
    ];
    $assertSame(true, $plugin->plgVmConfirmedOrder($cart, $order), 'plgVmConfirmedOrder returns true for matching method');
    $stored = $plugin->storedData[0] ?? [];
    $assertSame('InPost Paczkomat', $stored['shipment_name'] ?? null, 'plgVmConfirmedOrder stores bare method name');
    $assertSame(0.0, $stored['shipment_cost'] ?? null, 'plgVmConfirmedOrder stores 0.0 cost when free shipping applies');
    $assertSame(0.0, $stored['shipment_package_fee'] ?? null, 'plgVmConfirmedOrder stores 0.0 package_fee when free shipping applies');
    $assertSame('WAW01N', $stored['locker_code'] ?? null, 'plgVmConfirmedOrder reads legacy shim slot and sanitizes locker code');
    $assertSame('Warszawa Złota 1', $stored['locker_address'] ?? null, 'plgVmConfirmedOrder reads legacy shim slot and sanitizes locker address');
    $assertSame(42, $app->session->get('plgVmShipmentParcellocker.confirmed_order_id', 0), 'Session marks confirmed_order_id=42 after confirmed order');
    $assertSame('customer-42', $app->session->get('user'), 'Unrelated session key user survives order confirmation');
    $assertSame('cart-payload', $app->session->get('vmcart'), 'Unrelated session key vmcart survives order confirmation');

    // Failed payment return to cart: $cart->virtuemart_order_id is still 42 -> locker preserved!
    $cart->virtuemart_order_id = 42;
    $cart->virtuemart_shipmentmethod_id = 10;
    $htmlIn = [];
    $plugin->plgVmDisplayListFEShipment($cart, 10, $htmlIn);
    $assertSame('<b>WAW01N</b>', $app->session->get('plgVmShipmentParcellocker.locker_code', ''), 'Failed payment return to cart (order_id=42) preserves session locker');

    // Payment succeeds -> VM calls $cart->emptyCart() which resets $cart->virtuemart_order_id = false
    $cart->virtuemart_order_id = false;
    $plugin->plgVmDisplayListFEShipment($cart, 10, $htmlIn);
    $assertSame('', $app->session->get('plgVmShipmentParcellocker.locker_code', ''), 'Session locker_code cleared once cart->virtuemart_order_id is reset by emptyCart()');
    $assertSame('', $app->session->get('plgVmShipmentParcellocker.locker_address', ''), 'Session locker_address cleared once cart->virtuemart_order_id is reset by emptyCart()');
    $assertSame(0, $app->session->get('plgVmShipmentParcellocker.confirmed_order_id', 0), 'Session confirmed_order_id cleared once cart->virtuemart_order_id is reset');
    $assertSame('customer-42', $app->session->get('user'), 'Unrelated session key user survives deferred clearSessionLocker()');

    // Second order with method 2 (empty weight_unit defaults to KG, paid shipping)
    $cart->cartPrices = ['salesPrice' => 50.0];
    $order['details']['BT']->virtuemart_shipmentmethod_id = 11;
    $order['details']['BT']->virtuemart_order_id = 43;
    $plugin->plgVmConfirmedOrder($cart, $order);
    $stored2 = $plugin->storedData[1] ?? [];
    $assertSame('KG', $stored2['shipment_weight_unit'] ?? null, 'Empty weight_unit defaults to KG');
    $assertSame(15.0, $stored2['shipment_cost'] ?? null, 'Paid shipment cost stored correctly');
    $assertSame('', $stored2['locker_code'] ?? null, 'Second order does not reuse cleared locker from first order');

    // Foreign shipment method confirmation immediately clears any leftover parcel locker from session
    $app->session->set('plgVmShipmentParcellocker.locker_code', 'LEFTOVER01');
    $app->session->set('plgVmShipmentParcellocker.locker_address', 'Leftover Street 1');
    $order['details']['BT']->virtuemart_shipmentmethod_id = 99;
    $order['details']['BT']->virtuemart_order_id = 44;
    $assertSame(false, $plugin->plgVmConfirmedOrder($cart, $order), 'Foreign method plgVmConfirmedOrder returns false');
    $assertSame('', $app->session->get('plgVmShipmentParcellocker.locker_code', ''), 'Foreign method confirmation clears leftover parcel locker');
    $assertSame('', $app->session->get('plgVmShipmentParcellocker.locker_address', ''), 'Foreign method confirmation clears leftover parcel locker address');

    // Retry after a failed payment where VM creates a NEW order (reuseorders=0) and the confirm request
    // did not re-post the locker: VM puts the new order ID on the cart before plgVmConfirmedOrder runs.
    // The locker passed the checkout check in this request, so it must be stored, not dropped as stale.
    [$pRetry, $appRetry] = $resetEnv();
    $cartRetry = new VirtueMartCart();
    $cartRetry->cartPrices = ['salesPrice' => 50.0];
    $cartRetry->virtuemart_order_id = 43;
    $appRetry->session->set('plgVmShipmentParcellocker.locker_code', 'KRA01M');
    $appRetry->session->set('plgVmShipmentParcellocker.locker_address', 'Kraków, Rynek 1');
    $appRetry->session->set('plgVmShipmentParcellocker.confirmed_order_id', 42);
    $orderRetry = [
        'details' => [
            'BT' => (object) [
                'virtuemart_order_id'          => 43,
                'order_number'                 => 'ORD-43',
                'virtuemart_shipmentmethod_id' => 10,
            ],
        ],
    ];
    $assertSame(true, $pRetry->plgVmConfirmedOrder($cartRetry, $orderRetry), 'Retry order: plgVmConfirmedOrder returns true');
    $assertSame('KRA01M', $pRetry->storedData[0]['locker_code'] ?? null, 'Retry order: locker from the failed attempt is stored on the new order');
    $assertSame('Kraków, Rynek 1', $pRetry->storedData[0]['locker_address'] ?? null, 'Retry order: locker address is stored on the new order');
    $assertSame(43, $appRetry->session->get('plgVmShipmentParcellocker.confirmed_order_id', 0), 'Retry order: session now marks the new order as confirmed');

    // 6b. H3: Shipment-table store fails (3 failure shapes) -> order history fallback, vmError, session confirmed.
    // No retry and no runtime schema changes: the plugin always creates its own, current table.
    foreach (['id_zero', 'id_unset', 'false'] as $idx => $failShape) {
        [$pluginH3, $appH3, $dbH3] = $resetEnv();
        $pluginH3->storeBehaviorQueue = [$failShape];
        $appH3->session->set('plgVmShipmentParcellocker.locker_code', 'WAW-LONG-LOCKER-01');
        $appH3->session->set('plgVmShipmentParcellocker.locker_address', 'Warszawa, Dluga 10');
        $cartH3 = new VirtueMartCart();
        $cartH3->cartPrices = ['salesPrice' => 50.0];
        $orderH3Id = 500 + $idx;
        $orderH3 = [
            'details' => [
                'BT' => (object) [
                    'virtuemart_order_id'          => $orderH3Id,
                    'order_number'                 => 'ORD-' . $orderH3Id,
                    'virtuemart_shipmentmethod_id' => 10,
                    'order_status'                 => 'P',
                ],
            ],
        ];
        $assertSame(true, $pluginH3->plgVmConfirmedOrder($cartH3, $orderH3), "H3 ({$failShape}): plgVmConfirmedOrder returns true");
        $assertSame([], $pluginH3->storedData, "H3 ({$failShape}): store is attempted once, no retry");
        $assertSame([], $dbH3->alterQueries, "H3 ({$failShape}): no runtime schema changes");
        $assertSame(1, count($dbH3->historyInserts), "H3 ({$failShape}): locker saved to #__virtuemart_order_histories");
        $assertTrue(
            str_contains(TestTracker::$errors[0] ?? '', 'ORD-' . $orderH3Id) && str_contains(TestTracker::$errors[0] ?? '', 'WAW-LONG-LOCKER-01'),
            "H3 ({$failShape}): vmError includes order number and locker code"
        );
        $assertSame($orderH3Id, $appH3->session->get('plgVmShipmentParcellocker.confirmed_order_id', 0), "H3 ({$failShape}): Session marked confirmed");
    }

    // H3: Store fails -> inserts into #__virtuemart_order_histories, logs vmError, marks session confirmed
    [$pluginH3Hist, $appH3Hist, $dbH3Hist] = $resetEnv();
    $pluginH3Hist->storeBehaviorQueue = ['id_zero'];
    $appH3Hist->session->set('plgVmShipmentParcellocker.locker_code', 'KRA-FALLBACK-01');
    $appH3Hist->session->set('plgVmShipmentParcellocker.locker_address', 'Krakow, Floriańska 5');
    $cartH3Hist = new VirtueMartCart();
    $orderH3Hist = [
        'details' => [
            'BT' => (object) [
                'virtuemart_order_id'          => 601,
                'order_number'                 => 'ORD-601',
                'virtuemart_shipmentmethod_id' => 10,
                'order_status'                 => 'C',
            ],
        ],
    ];
    $assertSame(true, $pluginH3Hist->plgVmConfirmedOrder($cartH3Hist, $orderH3Hist), 'H3 (store fails): returns true');
    $assertSame(1, count($dbH3Hist->historyInserts), 'H3 (store fails): inserts fallback row into #__virtuemart_order_histories');
    $histSql = $dbH3Hist->historyInserts[0] ?? '';
    $assertTrue(
        str_contains($histSql, '601')
        && str_contains($histSql, "'C'")
        && str_contains($histSql, '0,')
        && str_contains($histSql, 'KRA-FALLBACK-01, Krakow, Floriańska 5'),
        'H3 (store fails): history insert contains order ID, status, customer_notified=0, and locker code + address'
    );
    $assertSame(1, count(TestTracker::$errors), 'H3 (store fails): logs vmError');
    $assertSame(601, $appH3Hist->session->get('plgVmShipmentParcellocker.confirmed_order_id', 0), 'H3 (store fails): session marked confirmed when history fallback succeeds');

    // H3: Store AND history insert fail -> session locker left completely untouched
    [$pluginH3AllFail, $appH3AllFail, $dbH3AllFail] = $resetEnv();
    $pluginH3AllFail->storeBehaviorQueue = ['id_unset'];
    $dbH3AllFail->failHistoryInsert = true;
    $appH3AllFail->session->set('plgVmShipmentParcellocker.locker_code', 'POZ-SURVIVE-99');
    $appH3AllFail->session->set('plgVmShipmentParcellocker.locker_address', 'Poznan, Rynek 2');
    $orderH3AllFail = [
        'details' => [
            'BT' => (object) [
                'virtuemart_order_id'          => 602,
                'order_number'                 => 'ORD-602',
                'virtuemart_shipmentmethod_id' => 10,
            ],
        ],
    ];
    $assertSame(true, $pluginH3AllFail->plgVmConfirmedOrder($cartH3Hist, $orderH3AllFail), 'H3 (all fail): returns true');
    $assertSame(1, count(TestTracker::$errors), 'H3 (all fail): logs vmError');
    $assertSame(0, $appH3AllFail->session->get('plgVmShipmentParcellocker.confirmed_order_id', 0), 'H3 (all fail): does NOT mark session confirmed');
    $assertSame('POZ-SURVIVE-99', $appH3AllFail->session->get('plgVmShipmentParcellocker.locker_code', ''), 'H3 (all fail): preserves session locker code untouched');
    $assertSame('Poznan, Rynek 2', $appH3AllFail->session->get('plgVmShipmentParcellocker.locker_address', ''), 'H3 (all fail): preserves session locker address untouched');

    // 6c. plgVmConfirmedOrder branches not covered above: unknown method and non-positive order ID
    [$pluginBr, $appBr] = $resetEnv();
    $appBr->session->set('plgVmShipmentParcellocker.locker_code', 'GDY01M');
    $appBr->session->set('plgVmShipmentParcellocker.locker_address', 'Gdynia, Morska 1');
    $appBr->session->set('user', 'customer-7');
    $cartBr = new VirtueMartCart();
    $cartBr->cartPrices = ['salesPrice' => 50.0];
    $orderBr = [
        'details' => [
            'BT' => (object) [
                'virtuemart_order_id'          => 901,
                'order_number'                 => 'ORD-901',
                'virtuemart_shipmentmethod_id' => 12345,
            ],
        ],
    ];
    $assertSame(null, $pluginBr->plgVmConfirmedOrder($cartBr, $orderBr), 'Unknown method: plgVmConfirmedOrder returns null');
    $assertSame([], $pluginBr->storedData, 'Unknown method: nothing is stored');
    $assertSame('', $appBr->session->get('plgVmShipmentParcellocker.locker_code', ''), 'Unknown method: session locker code cleared');
    $assertSame('', $appBr->session->get('plgVmShipmentParcellocker.locker_address', ''), 'Unknown method: session locker address cleared');
    $assertSame('customer-7', $appBr->session->get('user'), 'Unknown method: unrelated session key survives');

    $appBr->session->set('plgVmShipmentParcellocker.locker_code', 'GDY01M');
    $appBr->session->set('plgVmShipmentParcellocker.locker_address', 'Gdynia, Morska 1');
    $orderBr['details']['BT']->virtuemart_shipmentmethod_id = 10;
    $orderBr['details']['BT']->virtuemart_order_id = 0;
    $assertSame(true, $pluginBr->plgVmConfirmedOrder($cartBr, $orderBr), 'Order ID 0: plgVmConfirmedOrder returns true');
    $assertSame('GDY01M', $pluginBr->storedData[0]['locker_code'] ?? null, 'Order ID 0: row is still stored with the session locker');
    $assertSame('', $appBr->session->get('plgVmShipmentParcellocker.locker_code', ''), 'Order ID 0: session locker cleared instead of marked');
    $assertSame(0, $appBr->session->get('plgVmShipmentParcellocker.confirmed_order_id', 0), 'Order ID 0: confirmed-order marker not set');

    // Missing or non-object BT and non-array $order behave like the unknown-method branch, without PHP warnings
    $brInvalidOrders = [
        'missing BT'            => ['details' => []],
        'missing details'       => [],
        'BT null'               => ['details' => ['BT' => null]],
        'BT array'              => ['details' => ['BT' => ['virtuemart_order_id' => 902, 'virtuemart_shipmentmethod_id' => 10]]],
        'BT without method id'  => ['details' => ['BT' => (object) ['virtuemart_order_id' => 903, 'order_number' => 'ORD-903']]],
        'order null'            => null,
        'order string'          => 'ORD-904',
        'order int'             => 904,
        'order object'          => (object) ['details' => ['BT' => (object) ['virtuemart_shipmentmethod_id' => 10]]],
    ];
    foreach ($brInvalidOrders as $brLabel => $brOrder) {
        [$pluginBi, $appBi] = $resetEnv();
        $appBi->session->set('plgVmShipmentParcellocker.locker_code', 'GDY01M');
        $appBi->session->set('plgVmShipmentParcellocker.locker_address', 'Gdynia, Morska 1');
        $appBi->session->set('plgVmShipmentParcellocker.confirmed_order_id', 900);
        $appBi->session->set('user', 'customer-7');

        try {
            $brResult = $pluginBi->plgVmConfirmedOrder(new VirtueMartCart(), $brOrder);
            $brError = '';
        } catch (\Throwable $e) {
            $brResult = 'exception';
            $brError = get_class($e) . ': ' . $e->getMessage();
        }

        $assertSame('', $brError, "Invalid order ({$brLabel}): no PHP warning or error");
        $assertSame(null, $brResult, "Invalid order ({$brLabel}): plgVmConfirmedOrder returns null");
        $assertSame([], $pluginBi->storedData, "Invalid order ({$brLabel}): nothing is stored");
        $assertSame('', $appBi->session->get('plgVmShipmentParcellocker.locker_code', ''), "Invalid order ({$brLabel}): session locker code cleared");
        $assertSame('', $appBi->session->get('plgVmShipmentParcellocker.locker_address', ''), "Invalid order ({$brLabel}): session locker address cleared");
        $assertSame(0, $appBi->session->get('plgVmShipmentParcellocker.confirmed_order_id', 0), "Invalid order ({$brLabel}): confirmed-order marker cleared");
        $assertSame('customer-7', $appBi->session->get('user'), "Invalid order ({$brLabel}): unrelated session key survives");
    }

    // 6d. plgVmOnStoreParcelLockerForOrder integration trigger (session-free storage for other plugins)
    $trOrder = static function (int $id, int $methodId = 10): array {
        return [
            'details' => [
                'BT' => (object) [
                    'virtuemart_order_id'          => $id,
                    'order_number'                 => 'ORD-' . $id,
                    'virtuemart_shipmentmethod_id' => $methodId,
                    'order_status'                 => 'P',
                ],
            ],
        ];
    };
    $trCart = static function (float $price): VirtueMartCart {
        $c = new VirtueMartCart();
        $c->cartPrices = ['salesPrice' => $price];
        return $c;
    };

    // 1. Sanitized storage
    [$trP, $trA] = $resetEnv();
    $trCartObj = $trCart(50.0);
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCartObj, $trOrder(801), "  <b>RSL218</b>\x07 ", "<i>Warszawa</i>\n  ul. Prosta 1\t"), 'Trigger: returns true for valid input');
    $assertSame(1, count($trP->storedData), 'Trigger: exactly one row stored');
    $assertSame('RSL218', $trP->storedData[0]['locker_code'] ?? null, 'Trigger: locker code sanitized');
    $assertSame('Warszawa ul. Prosta 1', $trP->storedData[0]['locker_address'] ?? null, 'Trigger: locker address sanitized');
    $assertSame(801, (int) ($trP->storedData[0]['virtuemart_order_id'] ?? 0), 'Trigger: row has order id');
    $assertSame('ORD-801', $trP->storedData[0]['order_number'] ?? null, 'Trigger: row has order number');
    $assertSame(10, (int) ($trP->storedData[0]['virtuemart_shipmentmethod_id'] ?? 0), 'Trigger: row has shipment method id');
    [$trP] = $resetEnv();
    $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(802), str_repeat('A', 60), str_repeat('Ł', 320));
    $assertSame(50, mb_strlen((string) ($trP->storedData[0]['locker_code'] ?? ''), 'UTF-8'), 'Trigger: 60-char code cut to 50 chars');
    $assertSame(300, mb_strlen((string) ($trP->storedData[0]['locker_address'] ?? ''), 'UTF-8'), 'Trigger: 320-char multibyte address cut to 300 chars');

    // 2. Parity with plgVmConfirmedOrder
    [$trPA, $trAA] = $resetEnv();
    $trAA->session->set('plgVmShipmentParcellocker.locker_code', 'RSL218');
    $trPA->plgVmConfirmedOrder($trCart(50.0), $trOrder(803));
    [$trPB] = $resetEnv();
    $trPB->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(803), 'RSL218');
    $trRowA = $trPA->storedData[0] ?? [];
    $trRowB = $trPB->storedData[0] ?? [];
    foreach (['shipment_name', 'order_weight', 'shipment_weight_unit', 'shipment_cost', 'shipment_package_fee', 'tax_id', 'locker_code', 'virtuemart_order_id', 'order_number', 'virtuemart_shipmentmethod_id'] as $trKey) {
        $assertSame($trRowA[$trKey] ?? 'missingA', $trRowB[$trKey] ?? 'missingB', "Trigger: parity with plgVmConfirmedOrder for {$trKey}");
    }
    $assertSame(12.5, $trRowB['shipment_cost'] ?? null, 'Trigger: paid shipment cost is 12.5');
    $assertSame(2.5, $trRowB['shipment_package_fee'] ?? null, 'Trigger: package fee is 2.5');

    // 3. Free shipping
    [$trP] = $resetEnv();
    $trP->plgVmOnStoreParcelLockerForOrder($trCart(250.0), $trOrder(804), 'RSL218');
    $assertSame(0.0, $trP->storedData[0]['shipment_cost'] ?? null, 'Trigger: free shipping stores 0.0 cost');
    $assertSame(0.0, $trP->storedData[0]['shipment_package_fee'] ?? null, 'Trigger: free shipping stores 0.0 package fee');

    // 4. Currency conversion
    [$trP, , , $trM1] = $resetEnv();
    $trP->currencyRates[47] = 4.0;
    $trM1->currency_id = 47;
    $trM1->cost = '5,00';
    $trM1->package_fee = '1,25';
    $trM1->free_shipment = '100,00';
    $trP->plgVmOnStoreParcelLockerForOrder($trCart(250.0), $trOrder(805), 'RSL218');
    $assertSame(20.0, $trP->storedData[0]['shipment_cost'] ?? null, 'Trigger: currency conversion applied to cost');
    $assertSame(5.0, $trP->storedData[0]['shipment_package_fee'] ?? null, 'Trigger: currency conversion applied to package fee');

    // 5. Already converted method
    [$trP, , , $trM1] = $resetEnv();
    $trP->currencyRates[47] = 4.0;
    $trM1->currency_id = 47;
    $trM1->cost = '5,00';
    $trM1->package_fee = '1,25';
    $trM1->free_shipment = '100,00';
    $trP->convertToVendorCurrency($trP->pluginMethods[10]);
    $assertTrue(!empty($trP->pluginMethods[10]->converted), 'Trigger: method flagged as converted');
    $trP->plgVmOnStoreParcelLockerForOrder($trCart(250.0), $trOrder(806), 'RSL218');
    $assertSame(20.0, $trP->storedData[0]['shipment_cost'] ?? null, 'Trigger: already converted cost is not converted twice');
    $assertSame(5.0, $trP->storedData[0]['shipment_package_fee'] ?? null, 'Trigger: already converted fee is not converted twice');

    // 6. Empty codes
    foreach (['', '   ', "\x00\x01\t", ['RSL218']] as $trIdx => $trBadCode) {
        [$trP] = $resetEnv();
        $assertSame(false, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(807), $trBadCode), "Trigger: empty/invalid code variant {$trIdx} returns false");
        $assertSame([], $trP->storedData, "Trigger: empty/invalid code variant {$trIdx} stores nothing");
    }

    // 7. Unknown and foreign method
    foreach ([12345, 99] as $trMid) {
        [$trP] = $resetEnv();
        $assertSame(null, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(808, $trMid), 'RSL218'), "Trigger: method {$trMid} returns null");
        $assertSame([], $trP->storedData, "Trigger: method {$trMid} stores nothing");
    }

    // 8. Invalid input
    $trInvalid = [
        'details empty'  => ['details' => []],
        'BT as array'    => ['details' => ['BT' => ['virtuemart_order_id' => 809, 'virtuemart_shipmentmethod_id' => 10]]],
        'order id 0'     => $trOrder(0),
        'order id -5'    => $trOrder(-5),
        'order null'     => null,
        'order string'   => 'x',
    ];
    foreach ($trInvalid as $trLabel => $trBadOrder) {
        [$trP] = $resetEnv();
        $assertSame(false, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trBadOrder, 'RSL218'), "Trigger: invalid input ({$trLabel}) returns false");
        $assertSame([], $trP->storedData, "Trigger: invalid input ({$trLabel}) stores nothing");
    }

    // 9. Session untouched
    $trPreset = static function ($app): void {
        $app->session->set('user', 'customer-1');
        $app->session->set('vmcart', 'payload');
        $app->session->set('plgVmShipmentParcellocker.locker_code', 'WAW99X');
        $app->session->set('plgVmShipmentParcellocker.locker_address', 'Other street');
    };
    [$trP, $trA] = $resetEnv();
    $trPreset($trA);
    $trSnap = $trA->session->store;
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(810), 'RSL218'), 'Trigger: stores with preset session');
    $assertSame($trSnap, $trA->session->store, 'Trigger: session store identical after storing');
    $assertSame(0, $trA->session->get('plgVmShipmentParcellocker.confirmed_order_id', 0), 'Trigger: confirmed_order_id marker absent');
    $assertTrue(!isset($trA->session->store['plgVmShipmentParcellocker']['confirmed_order_id']), 'Trigger: marker key not present in raw store');
    $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(810), 'KRA01M');
    $assertSame($trSnap, $trA->session->store, 'Trigger: session store identical after conflict path');
    $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(811), '   ');
    $assertSame($trSnap, $trA->session->store, 'Trigger: session store identical after empty-code path');
    [$trP, $trA, $trDb] = $resetEnv();
    $trPreset($trA);
    $trSnap = $trA->session->store;
    $trP->storeBehaviorQueue = ['id_unset'];
    $trDb->failHistoryInsert = true;
    $assertSame(false, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(811), 'RSL218'), 'Trigger: nothing-saved path returns false');
    $assertSame($trSnap, $trA->session->store, 'Trigger: session store identical after nothing-saved path');
    $trDb->failHistoryInsert = false;
    $trP->storeBehaviorQueue = ['id_zero'];
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(819), 'RSL218'), 'Trigger: history-fallback path returns true');
    $assertSame($trSnap, $trA->session->store, 'Trigger: session store identical after history-fallback path');

    // 10. Idempotency and conflict
    [$trP] = $resetEnv();
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(812), 'RSL218'), 'Trigger: first call returns true');
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(812), 'RSL218'), 'Trigger: same call again returns true');
    $assertSame(1, count($trP->storedData), 'Trigger: idempotent call keeps one row');
    $assertSame(false, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(812), 'KRA01M'), 'Trigger: different code returns false');
    $assertSame('RSL218', $trP->storedData[0]['locker_code'] ?? null, 'Trigger: conflicting code leaves row untouched');
    $assertSame(1, count($trP->storedData), 'Trigger: conflict keeps one row');
    $trLastErr = (string) (TestTracker::$errors[count(TestTracker::$errors) - 1] ?? '');
    $assertTrue(
        str_contains($trLastErr, 'ORD-812') && str_contains($trLastErr, 'RSL218') && str_contains($trLastErr, 'KRA01M'),
        'Trigger: conflict vmError names order number, old and new locker'
    );

    // 11. Misses are not cached
    [$trP] = $resetEnv();
    $assertSame(null, $trP->exposeGetOrderShipmentRecord(813), 'Trigger: record lookup before storing returns null');
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(813), 'RSL218'), 'Trigger: stores after a cached-miss lookup');
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(813), 'RSL218'), 'Trigger: identical repeated call returns true');
    $assertSame(1, count($trP->storedData), 'Trigger: repeated call after lookup keeps one row');

    // 12. Storage failure
    [$trP, , $trDb] = $resetEnv();
    $trP->storeBehaviorQueue = ['id_zero'];
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(814), 'RSL218'), 'Trigger: store failure with history fallback returns true');
    $assertSame(1, count($trDb->historyInserts), 'Trigger: one history insert on store failure');
    $assertTrue(str_contains($trDb->historyInserts[0] ?? '', 'RSL218'), 'Trigger: history insert contains the code');
    $assertSame(1, count(TestTracker::$errors), 'Trigger: one vmError on store failure');
    $assertSame([], $trP->storedData, 'Trigger: nothing stored on store failure');
    foreach (['id_unset', 'false'] as $trShape) {
        [$trP, , $trDb] = $resetEnv();
        $trP->storeBehaviorQueue = [$trShape];
        $trDb->failHistoryInsert = true;
        $assertSame(false, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(815), 'RSL218'), "Trigger: store ({$trShape}) and history failure returns false");
    }

    // 13. Visibility
    $trRef = new \ReflectionMethod(plgVmShipmentParcellocker::class, 'plgVmOnStoreParcelLockerForOrder');
    $assertTrue($trRef->isPublic(), 'Trigger: method is public');
    $assertTrue(str_starts_with($trRef->getName(), 'plgVm'), 'Trigger: name starts with plgVm');
    $assertTrue(!str_starts_with($trRef->getName(), '_') && !str_starts_with($trRef->getName(), 'on'), 'Trigger: name does not start with _ or on, so VirtueMart 4.8.10 registers it as a listener');

    // 14. Empty cartPrices
    foreach ([[], null] as $trIdx => $trPrices) {
        [$trP] = $resetEnv();
        $trCartE = new VirtueMartCart();
        $trCartE->cartPrices = $trPrices;
        $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCartE, $trOrder(816), 'RSL218'), "Trigger: empty cartPrices variant {$trIdx} returns true");
        $assertSame(12.5, $trP->storedData[0]['shipment_cost'] ?? null, "Trigger: empty cartPrices variant {$trIdx} charges full cost");
    }

    // 15. Existing row with empty locker code
    [$trP] = $resetEnv();
    $trP->plgVmConfirmedOrder($trCart(50.0), $trOrder(817));
    $assertSame(1, count($trP->storedData), 'Trigger: back-office row created');
    $assertSame('', $trP->storedData[0]['locker_code'] ?? null, 'Trigger: back-office row has empty locker code');
    $trSnapRow = $trP->storedData[0];
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(817), 'RSL218', 'Gdańsk, Długa 5'), 'Trigger: fills empty locker on existing row');
    $assertSame(1, count($trP->storedData), 'Trigger: fill keeps one row');
    $assertSame($trSnapRow['id'] ?? null, $trP->storedData[0]['id'] ?? 'x', 'Trigger: fill keeps row id');
    $assertSame('RSL218', $trP->storedData[0]['locker_code'] ?? null, 'Trigger: fill sets locker code');
    $assertSame('Gdańsk, Długa 5', $trP->storedData[0]['locker_address'] ?? null, 'Trigger: fill sets locker address');
    $trExpect = $trSnapRow;
    $trExpect['locker_code'] = 'RSL218';
    $trExpect['locker_address'] = 'Gdańsk, Długa 5';
    $assertSame($trExpect, $trP->storedData[0], 'Trigger: fill leaves every other column unchanged');
    $assertSame('', $trP->orderDataCache[817]->locker_code ?? null, 'Trigger: per-request cache still holds the old row, like VirtueMart');
    $assertSame(true, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(817), 'RSL218', 'Gdańsk, Długa 5'), 'Trigger: second fill with stale cache returns true');
    $assertSame(1, count($trP->storedData), 'Trigger: second fill keeps one row');
    $assertSame($trExpect, $trP->storedData[0], 'Trigger: second fill keeps same values');
    [$trP] = $resetEnv();
    $trP->plgVmConfirmedOrder($trCart(50.0), $trOrder(818));
    $trP->storeBehaviorQueue = ['id_zero'];
    $assertSame(false, $trP->plgVmOnStoreParcelLockerForOrder($trCart(50.0), $trOrder(818), 'RSL218'), 'Trigger: failed in-place update returns false');
    $assertSame('', $trP->storedData[0]['locker_code'] ?? null, 'Trigger: failed update keeps empty locker code');

    // Static scan: no 3-arg session calls or session->clear() in src/ and no dead session hooks (H2, L4, L9)
    $srcParcellocker = (string) file_get_contents(dirname(__DIR__) . '/src/parcellocker.php');
    $assertSame(0, preg_match('/->\s*(?:get|set)\s*\([^;()]*,[^;()]*,/', $srcParcellocker), 'H2: Zero 3-argument session->get/set calls in src/parcellocker.php');
    $assertSame(0, preg_match('/->\s*clear\s*\(/', $srcParcellocker), 'H2: Zero session->clear() calls in src/parcellocker.php');
    $assertTrue(str_contains($srcParcellocker, "require VMPATH_PLUGINLIBS . DIRECTORY_SEPARATOR . 'vmpsplugin.php';"), 'L4: Fallback require uses VMPATH_PLUGINLIBS');
    $assertTrue(!method_exists(plgVmShipmentParcellocker::class, 'plgVmOnUpdateOrderShipment'), 'L9: Does not declare plgVmOnUpdateOrderShipment');
    $assertTrue(!method_exists(plgVmShipmentParcellocker::class, 'plgVmOnAddToCart'), 'L9: Does not declare plgVmOnAddToCart');

    // 7. plgVmOnShowOrderFEShipment, M6 unpublished method fallback, L2 getOrderShipmentRecord, L3 duplicate guard, L5 dead print hook removed
    [$plugin, , $fakeDb] = $resetEnv();
    $assertTrue(!method_exists(plgVmShipmentParcellocker::class, 'plgVmonShowOrderPrint'), 'L5: Dead plgVmonShowOrderPrint hook is removed');
    $fakeDb->nextRow = null;
    $assertSame(null, $plugin->exposeGetOrderShipmentRecord(999), 'L2: getOrderShipmentRecord() maps getDataByOrderId() false to null');
    $assertSame(null, $plugin->exposeGetOrderShipmentRecord(0), 'L2: getOrderShipmentRecord(0) returns null');

    $plugin->orderDataCache = [];
    $fakeDb->nextRow = (object) [
        'locker_code'       => 'KRA01M<script>',
        'locker_address' => 'Krakow, "Rynek" 1',
    ];
    $feName = '';
    $plugin->plgVmOnShowOrderFEShipment(42, 10, $feName);
    $assertTrue(str_contains($feName, 'KRA01M'), 'FE order view appends locker code');
    $assertTrue(str_contains($feName, 'Krakow, &quot;Rynek&quot; 1'), 'FE order view escapes and appends locker address');

    // L3: Locker "Paczkomat" or "24" is shown even when the method name contains those words
    foreach (['Paczkomat', '24'] as $idx => $wordLocker) {
        $plugin->orderDataCache = [];
        $wordMethodName = '<span class="vmshipment_name">InPost Paczkomat 24/7</span>';
        $fakeDb->nextRow = (object) [
            'shipment_name'     => $wordMethodName,
            'locker_code'       => $wordLocker,
            'locker_address' => 'Warszawa 1',
        ];
        $plugin->plgVmOnShowOrderFEShipment(44 + $idx, 10, $wordMethodName);
        $assertTrue(
            str_contains($wordMethodName, ': ' . $wordLocker . ', Warszawa 1</b>'),
            "L3: Locker '{$wordLocker}' is not hidden when method name also contains '{$wordLocker}'"
        );
    }

    // Foreign method returns null and leaves $feName untouched
    $plugin->orderDataCache = [];
    $foreignFeName = 'Courier';
    $fakeDb->nextRow = (object) [
        'virtuemart_shipmentmethod_id' => 10,
        'shipment_name'                => 'InPost Paczkomat',
        'locker_code'                  => 'KRA01M',
    ];
    $assertSame(null, $plugin->plgVmOnShowOrderFEShipment(46, 99, $foreignFeName), 'Foreign method FE hook returns null');
    $assertSame('Courier', $foreignFeName, 'Foreign method FE hook leaves name untouched');

    // M6: When method 10 is unpublished/deleted (selectedThisByMethodId(10) returns false), FE and BE still render if DB row matches method 10
    [$pluginM6, , $dbM6] = $resetEnv();
    unset($pluginM6->pluginMethods[10]); // Simulate unpublished/deleted method 10
    $dbM6->nextRow = (object) [
        'virtuemart_shipmentmethod_id' => 10,
        'shipment_name'                => 'InPost Paczkomat (Archived)',
        'order_weight'                 => '1.0000',
        'shipment_weight_unit'         => 'KG',
        'shipment_cost'                => '12.50',
        'shipment_package_fee'         => '0.00',
        'tax_id'                       => 0,
        'locker_code'                  => 'ARCH01N',
        'locker_address'               => 'Warszawa, Archiwalna 1',
    ];
    $feM6Name = '';
    $pluginM6->plgVmOnShowOrderFEShipment(88, 10, $feM6Name);
    $assertTrue(
        str_contains($feM6Name, 'InPost Paczkomat (Archived)')
        && str_contains($feM6Name, 'ARCH01N, Warszawa, Archiwalna 1'),
        'M6: Unpublished method FE hook populates name from DB row and appends locker details'
    );
    $beM6Html = (string) $pluginM6->plgVmOnShowOrderBEShipment(88, 10);
    $assertTrue(
        str_contains($beM6Html, 'InPost Paczkomat (Archived)') && str_contains($beM6Html, 'ARCH01N'),
        'M6: Deleted/unpublished method BE hook still renders order shipment table when DB row matches method ID'
    );
    $foreignM6Name = 'Other Carrier';
    $pluginM6->plgVmOnShowOrderFEShipment(88, 99, $foreignM6Name);
    $assertSame('Other Carrier', $foreignM6Name, 'M6: Unpublished fallback leaves foreign method 99 untouched on FE');
    $assertSame(null, $pluginM6->plgVmOnShowOrderBEShipment(88, 99), 'M6: Unpublished fallback returns null for foreign method 99 on BE');

    // Order views: stored method name renders unchanged, plus the escaped locker
    [$pX1e, , $dbX1e] = $resetEnv();
    $dbX1e->nextRow = (object) [
        'virtuemart_shipmentmethod_id' => 10,
        'shipment_name'                => 'InPost Paczkomat',
        'order_weight'                 => '1.0000',
        'shipment_weight_unit'         => 'KG',
        'shipment_cost'                => '10.00',
        'shipment_package_fee'         => '0.00',
        'tax_id'                       => 0,
        'locker_code'                  => 'V200A',
        'locker_address'               => 'Lublin, Nowa 3',
    ];
    $feX1e = 'InPost Paczkomat';
    $pX1e->plgVmOnShowOrderFEShipment(813, 10, $feX1e);
    $beX1e = (string) $pX1e->plgVmOnShowOrderBEShipment(813, 10);
    $assertSame(
        'InPost Paczkomat <b class="parcellocker_title">Parcel locker: V200A, Lublin, Nowa 3</b>',
        $feX1e,
        'Order view (FE): stored method name unchanged plus escaped locker badge'
    );
    $assertTrue(
        str_contains($beX1e, '<td>InPost Paczkomat</td>') && str_contains($beX1e, '<td>V200A</td>'),
        'Order view (BE): stored method name unchanged and locker code shown'
    );

    // 8. plgVmOnShowOrderBEShipment: missing entry, empty tax, XSS escaping
    [$plugin, , $fakeDb] = $resetEnv();
    $fakeDb->nextRow = null;
    $missingHtml = (string) $plugin->plgVmOnShowOrderBEShipment(123, 10);
    $assertTrue(str_contains($missingHtml, '123'), 'BE order view handles missing record gracefully');

    $plugin->orderDataCache = [];
    $fakeDb->nextRow = (object) [
        'shipment_name'        => 'InPost Paczkomat',
        'order_weight'         => '2.5000',
        'shipment_weight_unit' => 'KG',
        'shipment_cost'        => '12.50',
        'shipment_package_fee' => '0.00',
        'tax_id'               => 999,
        'locker_code'          => '<b>WAW01N</b>',
        'locker_address'       => 'Ul. "Test" <script>alert(1)</script>',
    ];
    ShopFunctions::$taxes[999] = []; // Empty tax array must NOT trigger undefined array key warning
    $beHtml = (string) $plugin->plgVmOnShowOrderBEShipment(42, 10);
    $assertTrue(!str_contains($beHtml, '<b>WAW01N</b>') && str_contains($beHtml, 'WAW01N'), 'BE order view sanitizes and escapes locker code');
    $assertTrue(!str_contains($beHtml, '<script>alert(1)</script>'), 'BE order view sanitizes and escapes locker address');

    ShopFunctions::$taxes[1] = ['calc_value' => '20.0000', 'calc_value_mathop' => '+%'];
    $fakeDb->nextRow->tax_id = 1;
    $beTaxHtml = (string) $plugin->plgVmOnShowOrderBEShipment(42, 10);
    $assertTrue(str_contains($beTaxHtml, '20.0000 +%'), 'BE order view renders formatted VatTax calc rate');

    unset(ShopFunctions::$taxes[-1]);
    $fakeDb->nextRow->tax_id = -1;
    $beNoTaxHtml = (string) $plugin->plgVmOnShowOrderBEShipment(42, 10);
    $assertTrue(str_contains($beNoTaxHtml, 'COM_VIRTUEMART_PRODUCT_TAX_NONE'), 'BE order view translates tax_id=-1 as no tax');

    unset(ShopFunctions::$taxes[0]);
    $fakeDb->nextRow->tax_id = 0;
    $beDefaultTaxHtml = (string) $plugin->plgVmOnShowOrderBEShipment(42, 10);
    $assertTrue(str_contains($beDefaultTaxHtml, 'COM_VIRTUEMART_PRODUCT_TAX_NO_SPECIAL'), 'L8b: BE order view translates tax_id=0 as COM_VIRTUEMART_PRODUCT_TAX_NO_SPECIAL');

    // L8c: Positive and negative COM_VIRTUEMART_PLUGIN_COST_DISPLAY ("Discount/Fee") splitting in getPluginHtml
    [$pluginCostLbl, , , $methodCostLbl] = $resetEnv();
    vmText::$strings['COM_VIRTUEMART_PLUGIN_COST_DISPLAY'] = 'Discount/Fee';
    $feeHtml = $pluginCostLbl->getPluginHtml($methodCostLbl, 10, 12.5);
    $assertTrue(
        str_contains($feeHtml, '<span class="vmshipment_cost fee"> (Fee 12.50 PLN)</span>'),
        'L8c: Positive pluginSalesPrice uses second part of Discount/Fee with fee class'
    );
    $discountHtml = $pluginCostLbl->getPluginHtml($methodCostLbl, 10, -5.0);
    $assertTrue(
        str_contains($discountHtml, '<span class="vmshipment_cost discount"> (Discount -5.00 PLN)</span>'),
        'L8c: Negative pluginSalesPrice uses first part of Discount/Fee with discount class'
    );
    unset(vmText::$strings['COM_VIRTUEMART_PLUGIN_COST_DISPLAY']);

    // 8b. renderPluginName: shipment_logos rendering and view-scoped locker badge (M2 data-parcellocker-badge="1")
    [$pluginLogo, $appLogo, , $methodLogo] = $resetEnv();
    $methodLogo->shipment_logos = ['inpost.png'];
    $appLogo->session->set('plgVmShipmentParcellocker.locker_code', 'WAW01N');
    $appLogo->input->setData(['view' => 'cart']);
    $renderedCartName = $pluginLogo->renderPluginName($methodLogo);
    $assertTrue(str_contains($renderedCartName, '<img src="logo.png"'), 'renderPluginName outputs logo image when shipment_logos is set');
    $assertTrue(
        str_contains($renderedCartName, 'parcellocker_title')
        && str_contains($renderedCartName, 'data-parcellocker-badge="1"')
        && str_contains($renderedCartName, 'WAW01N'),
        'M2: renderPluginName appends locker badge with data-parcellocker-badge="1" on cart view'
    );
    $appLogo->input->setData(['view' => 'orders']);
    $renderedOrdersName = $pluginLogo->renderPluginName($methodLogo);
    $assertTrue(str_contains($renderedOrdersName, '<img src="logo.png"'), 'renderPluginName still renders logo image outside cart view');
    $assertTrue(!str_contains($renderedOrdersName, 'parcellocker_title'), 'renderPluginName omits cart locker badge outside cart view');

    // 9. Phase 2: External assets, AJAX cart bootstrap, CSP-clean markup, BS5 str_replace simulation, L8d inpost_config, M2/M5/L6/L7/L9
    // H1: plgVmDisplayListFEShipment registers external parcellocker.css and parcellocker.js even when checkConditions is not called / fails
    [$pluginDisplay, $appDisplay] = $resetEnv();
    $cartDisplay = new VirtueMartCart();
    $htmlBuckets = [];
    $pluginDisplay->plgVmDisplayListFEShipment($cartDisplay, 0, $htmlBuckets);
    /** @var HtmlDocument $displayDoc */
    $displayDoc = $appDisplay->document;
    $assertSame(1, count($displayDoc->wa->styles), 'H1: plgVmDisplayListFEShipment registers external parcellocker.css once in <head>');
    $assertSame('plg_vmshipment_parcellocker/parcellocker.css', $displayDoc->wa->styles[0]['uri'] ?? '', 'H1: Registered stylesheet URI is plg_vmshipment_parcellocker/parcellocker.css');
    $assertSame(1, count($displayDoc->wa->scripts), 'H1: plgVmDisplayListFEShipment registers external parcellocker.js once in <head>');
    $assertSame('plg_vmshipment_parcellocker/parcellocker.js', $displayDoc->wa->scripts[0]['uri'] ?? '', 'H1: Registered script URI is plg_vmshipment_parcellocker/parcellocker.js');
    $assertSame([], $displayDoc->wa->inlineStyles, 'H1/CSP: Zero inline styles added via WebAssetManager');
    $assertSame([], $displayDoc->wa->inlineScripts, 'H1/CSP: Zero inline scripts added via WebAssetManager');

    // Non-HTML document renders widget HTML without fatal error
    [$plugin, $app, , $method1, $method2] = $resetEnv();
    $app->document = new JsonDocument();
    $jsonOut = $plugin->getPluginHtml($method1, 10, 12.5);
    $assertTrue(str_contains($jsonOut, 'id="parcellocker_map_10"'), 'Non-HTML JsonDocument renders widget container without fatal error');

    // HtmlDocument with 2 token methods & language mapping + single external asset load + vmJsApi #cart-js bootstrap
    [$plugin, $app, , $method1, $method2] = $resetEnv();
    $method2->inpost_token = 'tok2';
    $method2->inpost_config = 'parcelCollectPayment';
    $app->language = new Language('de-DE');
    $html1 = $plugin->getPluginHtml($method1, 10, 12.5);
    $app->language = new Language('uk-UA');
    $html2 = $plugin->getPluginHtml($method2, 10, 0.0);

    /** @var HtmlDocument $doc */
    $doc = $app->document;
    $assertSame(1, count($doc->wa->styles), 'H1: External parcellocker.css registered once across multiple methods');
    $assertSame(1, count($doc->wa->scripts), 'H1: External parcellocker.js registered once across multiple methods');
    $assertSame([], $doc->wa->inlineStyles, 'H1/CSP: Zero inline styles registered by getPluginHtml');
    $assertSame([], $doc->wa->inlineScripts, 'H1/CSP: Zero inline scripts registered on WebAssetManager by getPluginHtml');
    // CSP: vmJsApi prints the bootstrap inline without a nonce, so a full page load (which already has
    // parcellocker.js in <head>) must not get it; only partial AJAX cart responses do.
    $assertTrue(!isset(vmJsApi::$scripts['parcellocker-cart']), 'H1/CSP: Full page render emits no inline #cart-js bootstrap');

    $app->input->setData(['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    $plugin->getPluginHtml($method1, 10, 12.5);
    $assertTrue(isset(vmJsApi::$scripts['parcellocker-cart']), 'H1: jQuery AJAX cart response emits #cart-js bootstrap');

    vmJsApi::$scripts = [];
    $app->input->setData(['tmpl' => 'component']);
    $plugin->getPluginHtml($method1, 10, 12.5);
    $assertTrue(isset(vmJsApi::$scripts['parcellocker-cart']), 'H1: VirtueMart AJAX cart update (tmpl=component) emits #cart-js bootstrap via vmJsApi::addJScript');
    $assertSame([], $doc->wa->inlineScripts, 'H1/CSP: AJAX render still registers no inline WebAssetManager scripts');
    $app->input->setData([]);
    $bootstrapScript = vmJsApi::$scripts['parcellocker-cart'] ?? '';
    $assertTrue(
        str_contains($bootstrapScript, '/media/plg_vmshipment_parcellocker/css/parcellocker.css?v=1.0.0')
        && str_contains($bootstrapScript, '/media/plg_vmshipment_parcellocker/js/parcellocker.js?v=1.0.0'),
        'H1: #cart-js bootstrap includes versioned asset URLs from HTMLHelper'
    );

    // H1 & A §3.5: Server HTML contains NO <inpost-geowidget> element, NO <a href="#"> map controls, and zero onclick/onkeydown/style attributes
    $assertTrue(!str_contains($html1, '<inpost-geowidget') && !str_contains($html2, '<inpost-geowidget'), 'H1/A §3.5: Server HTML contains no <inpost-geowidget> element (created in JS on first open)');
    $assertTrue(!str_contains($html1, '<a ') && !str_contains($html1, 'href="#"'), 'H1/A §2.2: Server HTML contains no <a href="#"> map controls');
    $assertSame(0, preg_match('/\b(?:onclick|onkeydown|style)\s*=/i', $html1), 'H1/CSP: Server HTML contains zero onclick=, onkeydown=, or inline style= attributes');
    $assertSame(2, substr_count($html1, '<button type="button"'), 'H1/A §2.2: Both map controls are real <button type="button"> elements');
    $assertTrue(str_contains($html1, 'data-parcellocker-action="toggle"') && str_contains($html1, 'data-parcellocker-action="close"'), 'H1: Map buttons carry data-parcellocker-action="toggle|close"');
    $assertTrue(str_contains($html1, 'aria-controls="parcellocker_map_10"') && substr_count($html1, 'aria-controls="parcellocker_map_10"') === 2, 'L9: Both open and close buttons carry aria-controls="parcellocker_map_10"');
    $assertTrue(str_contains($html1, '<label for="parcellocker_code_10">'), 'L9: Read-only code input has an associated <label for="parcellocker_code_10"> without class attribute');
    $assertTrue(str_contains($html1, 'data-sdk-base="https://geowidget.inpost.pl"'), 'H1: Production method renders data-sdk-base="https://geowidget.inpost.pl"');
    $assertTrue(str_contains($html1, 'data-language="en"'), 'de-DE maps GeoWidget data-language to en');
    $assertTrue(str_contains($html2, 'data-language="uk"'), 'uk-UA maps GeoWidget data-language to uk');
    $assertTrue(str_contains($html1, 'data-config="parcelCollect"'), 'L8d: Default method renders data-config="parcelCollect"');
    $assertTrue(str_contains($html2, 'data-config="parcelCollectPayment"'), 'L8d: COD method renders data-config="parcelCollectPayment"');
    $assertTrue(str_contains($html1, 'data-locker-prefix="'), 'M2: Widget wrapper includes data-locker-prefix attribute');
    $assertTrue(str_contains($html1, 'id="parcellocker_info_10"') && !preg_match('/\bid="[^"]*label/', $html1), 'GeoWidget info ID avoids VM BS5 str_replace(label) corruption (no id contains "label")');
    $assertTrue(
        str_contains($html1, 'class="btn btn-primary parcellocker-btn parcellocker-btn-open parcellocker-style-primary"')
        && str_contains($html1, 'class="btn btn-secondary parcellocker-btn parcellocker-btn-close parcellocker-style-secondary"'),
        'Default button_style renders primary open button and secondary close button'
    );

    // L8d: Invalid inpost_config normalizes to parcelCollect in both getPluginHtml and plgVmSetOnTablePluginShipment
    [$pCfg, , , $mCfg] = $resetEnv();
    $mCfg->inpost_config = 'invalidConfig';
    $cfgHtml = $pCfg->getPluginHtml($mCfg, 10, 12.5);
    $assertTrue(str_contains($cfgHtml, 'data-config="parcelCollect"'), 'L8d: Invalid inpost_config falls back to parcelCollect in getPluginHtml');
    $cfgSave = [
        'shipment_element'    => 'parcellocker',
        'shipment_jplugin_id' => 5,
        'inpost_config'       => 'parcelCollectPayment',
    ];
    $tblCfg = new stdClass();
    $pCfg->plgVmSetOnTablePluginShipment($cfgSave, $tblCfg);
    $assertSame('parcelCollectPayment', $cfgSave['inpost_config'], 'L8d: plgVmSetOnTablePluginShipment preserves valid parcelCollectPayment');
    $cfgSave['inpost_config'] = 'bogusMode';
    $pCfg->plgVmSetOnTablePluginShipment($cfgSave, $tblCfg);
    $assertSame('parcelCollect', $cfgSave['inpost_config'], 'L8d: plgVmSetOnTablePluginShipment normalizes invalid inpost_config to parcelCollect');

    // Verify external media files exist and include required rules/handlers (H1, M2, M5, L6, L7, L9)
    $feCssPath = dirname(__DIR__) . '/src/media/css/parcellocker.css';
    $admCssPath = dirname(__DIR__) . '/src/media/css/parcellocker-admin.css';
    $feJsPath = dirname(__DIR__) . '/src/media/js/parcellocker.js';
    $assertTrue(is_file($feCssPath), 'H1: src/media/css/parcellocker.css exists');
    $assertTrue(is_file($admCssPath), 'H1: src/media/css/parcellocker-admin.css exists');
    $assertTrue(is_file($feJsPath), 'H1: src/media/js/parcellocker.js exists');

    $feCssContent = (string) file_get_contents($feCssPath);
    $feJsContent = (string) file_get_contents($feJsPath);
    $assertTrue(str_contains($feCssContent, '.parcellocker-widget-wrapper input[type="text"].form-check-input'), 'A §2.1: parcellocker.css preserves BS5 .form-check-input reset on text inputs');
    $assertTrue(
        str_contains($feCssContent, ':where(.parcellocker-btn)')
        && str_contains($feCssContent, '.parcellocker-btn.parcellocker-style-inpost')
        && str_contains($feCssContent, '.parcellocker-btn-close')
        && str_contains($feCssContent, '.parcellocker-controls > label'),
        'parcellocker.css includes button styles and visually-hidden .parcellocker-controls > label rule'
    );
    $assertTrue(
        !str_contains($feCssContent, '100vw')
        && !str_contains($feCssContent, 'translateX(-50%)')
        && str_contains($feCssContent, '75dvh')
        && str_contains($feCssContent, 'min-height: 420px'),
        'L7: parcellocker.css removes 100vw/translateX(-50%) overflow hack and sets 75vh/75dvh with min-height: 420px on mobile'
    );
    $assertTrue(
        str_contains($feJsContent, 'window.ParcelLockerWidget')
        && str_contains($feJsContent, "customElements.get('inpost-geowidget')")
        && str_contains($feJsContent, "customElements.whenDefined('inpost-geowidget')")
        && str_contains($feJsContent, "document.createElement('inpost-geowidget')")
        && str_contains($feJsContent, 'console.warn')
        && str_contains($feJsContent, '[d.street, d.building_number].filter(Boolean).join')
        && str_contains($feJsContent, 'data-parcellocker-badge')
        && str_contains($feJsContent, '.parcellocker-error')
        && str_contains($feJsContent, 'data-parcellocker-manual'),
        'H1/M2/M5/L6/L9: parcellocker.js implements lazy GeoWidget creation, multi-env warning, badge/error sync, and manual Enter blocking'
    );

    // Test button_style presets and button_css_class override
    foreach ([
        'secondary' => ['btn btn-secondary parcellocker-btn parcellocker-btn-open parcellocker-style-secondary', 'btn btn-outline-secondary parcellocker-btn parcellocker-btn-close parcellocker-style-outline-secondary'],
        'outline'   => ['btn btn-outline-primary parcellocker-btn parcellocker-btn-open parcellocker-style-outline', 'btn btn-outline-secondary parcellocker-btn parcellocker-btn-close parcellocker-style-outline-secondary'],
        'inpost'    => ['btn parcellocker-btn parcellocker-btn-open parcellocker-style-inpost', 'btn btn-secondary parcellocker-btn parcellocker-btn-close parcellocker-style-secondary'],
        'link'      => ['btn btn-link parcellocker-btn-link parcellocker-btn-open', 'btn btn-link parcellocker-btn-link parcellocker-btn-close'],
        'bogus'     => ['btn btn-primary parcellocker-btn parcellocker-btn-open parcellocker-style-primary', 'btn btn-secondary parcellocker-btn parcellocker-btn-close parcellocker-style-secondary'],
    ] as $presetKey => [$expectedOpenCls, $expectedCloseCls]) {
        [$pBtn, , , $mBtn] = $resetEnv();
        $mBtn->button_style = $presetKey;
        $mBtn->button_css_class = '';
        $btnHtml = $pBtn->getPluginHtml($mBtn, 10, 12.5);
        $assertTrue(str_contains($btnHtml, 'class="' . $expectedOpenCls . '"'), "Preset '{$presetKey}' renders expected open button classes");
        $assertTrue(str_contains($btnHtml, 'class="' . $expectedCloseCls . '"'), "Preset '{$presetKey}' renders expected close button classes");
    }

    [$pCustom, , , $mCustom] = $resetEnv();
    $mCustom->button_style = 'primary';
    $mCustom->button_css_class = 'uk-button uk-button-primary bad"token onclick="alert(1)';
    $customHtml = $pCustom->getPluginHtml($mCustom, 10, 12.5);
    $assertTrue(
        str_contains($customHtml, 'uk-button uk-button-primary')
        && str_contains($customHtml, 'parcellocker-btn-custom parcellocker-btn-open')
        && str_contains($customHtml, 'parcellocker-btn-custom parcellocker-btn-close'),
        'Custom button_css_class applies sanitized classes with parcellocker-btn-custom hook classes'
    );
    $assertTrue(!str_contains($customHtml, 'btn-primary'), 'Custom button_css_class overrides preset btn-primary');
    $assertTrue(!str_contains($customHtml, 'onclick="alert(1)') && !str_contains($customHtml, 'bad"token'), 'Custom button_css_class prevents attribute breakout injection');

    // Sandbox mode sets sandbox data-sdk-base URL
    [$pluginSandbox, , , $methodSandbox] = $resetEnv();
    $methodSandbox->inpost_sandbox = '1';
    $sandboxHtml = $pluginSandbox->getPluginHtml($methodSandbox, 10, 12.5);
    $assertTrue(
        str_contains($sandboxHtml, 'data-sdk-base="https://sandbox-easy-geowidget-sdk.easypack24.net"'),
        'Sandbox mode sets data-sdk-base to sandbox GeoWidget SDK URL'
    );

    // Fallback manual mode without token registers front-end assets and M5 attributes
    [$pluginFallback, $appFallback, , , $methodFallback] = $resetEnv();
    $methodFallback->inpost_token = '';
    $fallbackHtml = $pluginFallback->getPluginHtml($methodFallback, 0, 0.0);
    /** @var HtmlDocument $fallbackDoc */
    $fallbackDoc = $appFallback->document;
    $assertSame(1, count($fallbackDoc->wa->styles), 'Manual fallback registers external parcellocker.css once');
    $assertSame(1, count($fallbackDoc->wa->scripts), 'Manual fallback registers external parcellocker.js once');
    $assertTrue(str_contains($fallbackHtml, 'maxlength="50"'), 'Manual fallback input enforces maxlength=50');
    $assertTrue(str_contains($fallbackHtml, 'e.g. WAW01N'), 'Manual fallback uses localized placeholder');
    $assertTrue(
        str_contains($fallbackHtml, 'data-parcellocker-manual="1"')
        && str_contains($fallbackHtml, 'autocomplete="off"')
        && str_contains($fallbackHtml, 'spellcheck="false"')
        && !str_contains($fallbackHtml, 'pattern=')
        && !str_contains($fallbackHtml, 'required'),
        'M5: Manual input carries data-parcellocker-manual="1", autocomplete="off", spellcheck="false", and no blocking pattern/required'
    );
    $assertTrue(!str_contains($fallbackHtml, 'id="parcellocker_map_'), 'Manual fallback does not render GeoWidget map container');

    // L10 / A §2.1: BS5 str_replace(['input', 'label'], ...) DOMDocument simulation across all shipped languages
    $trickyToken = 'eyJhbGciOiJIUzI1NiJ9.payload_with_input_and_label_substrings.sig_input_label';
    foreach (PARCELLOCKER_LANGUAGES as $bs5LangTag) {
        $langIniPath = dirname(__DIR__) . "/src/language/{$bs5LangTag}/{$bs5LangTag}.plg_vmshipment_parcellocker.ini";
        $parsedIni = parse_ini_file($langIniPath, false, INI_SCANNER_RAW);
        $assertTrue(is_array($parsedIni), "L10 ({$bs5LangTag}): Loaded INI for BS5 simulation");
        if (is_array($parsedIni)) {
            vmText::$strings = $parsedIni;
        }

        foreach (['token' => $trickyToken, 'manual' => ''] as $modeName => $modeToken) {
            [$pBs5, $appBs5, , $mBs5] = $resetEnv();
            $appBs5->language = new Language($bs5LangTag);
            $appBs5->session->set('plgVmShipmentParcellocker.locker_code', 'WAW_input_01');
            $appBs5->session->set('plgVmShipmentParcellocker.locker_address', 'Warszawa, label Street 2');
            $mBs5->inpost_token = $modeToken;
            $mBs5->button_css_class = 'btn-custom-input btn-custom-label';

            $rawHtml = $pBs5->getPluginHtml($mBs5, 10, 12.5);
            $bs5Html = str_replace(
                ['input', 'label'],
                ['input class="form-check-input me-1"', 'label class="form-check-label"'],
                $rawHtml
            );

            // Check raw HTML before str_replace has zero class attributes on any <input> or <label>
            $assertSame(
                0,
                preg_match('/<(?:input|label)\b[^>]*\bclass\s*=/i', $rawHtml),
                "L10 ({$bs5LangTag} {$modeName}): Raw plugin HTML has no class attribute on <input> or <label>"
            );
            // Check after BS5 str_replace that no <input> or <label> has duplicate class attributes
            $assertSame(
                0,
                preg_match('/<(?:input|label)\b[^>]*\bclass\s*=[^>]*\bclass\s*=/i', $bs5Html),
                "L10 ({$bs5LangTag} {$modeName}): After BS5 str_replace, every <input> and <label> has exactly one class attribute"
            );

            $domRaw = new \DOMDocument();
            $domBs5 = new \DOMDocument();
            libxml_use_internal_errors(true);
            $domRaw->loadHTML('<?xml encoding="utf-8" ?><div id="root">' . $rawHtml . '</div>');
            $domBs5->loadHTML('<?xml encoding="utf-8" ?><div id="root">' . $bs5Html . '</div>');
            libxml_clear_errors();

            $rawInputs = $domRaw->getElementsByTagName('input');
            $bs5Inputs = $domBs5->getElementsByTagName('input');
            $assertSame($rawInputs->length, $bs5Inputs->length, "L10 ({$bs5LangTag} {$modeName}): Input element count preserved after BS5 str_replace");

            for ($i = 0; $i < $rawInputs->length; $i++) {
                /** @var \DOMElement $ri */
                $ri = $rawInputs->item($i);
                /** @var \DOMElement $bi */
                $bi = $bs5Inputs->item($i);
                $assertSame('form-check-input me-1', $bi->getAttribute('class'), "L10 ({$bs5LangTag} {$modeName}): Input #{$i} has BS5 class attribute");
                foreach (['id', 'name', 'value', 'placeholder', 'data-parcellocker-manual', 'data-method-id'] as $attrName) {
                    $assertSame(
                        $ri->getAttribute($attrName),
                        $bi->getAttribute($attrName),
                        "L10 ({$bs5LangTag} {$modeName}): Input #{$i} attribute '{$attrName}' is byte-identical after BS5 str_replace"
                    );
                }
            }

            $rawLabels = $domRaw->getElementsByTagName('label');
            $bs5Labels = $domBs5->getElementsByTagName('label');
            for ($i = 0; $i < $rawLabels->length; $i++) {
                /** @var \DOMElement $rl */
                $rl = $rawLabels->item($i);
                /** @var \DOMElement $bl */
                $bl = $bs5Labels->item($i);
                $assertSame($rl->getAttribute('for'), $bl->getAttribute('for'), "L10 ({$bs5LangTag} {$modeName}): Label #{$i} 'for' attribute is byte-identical");
            }

            if ($modeName === 'token') {
                $xpathRaw = new \DOMXPath($domRaw);
                $xpathBs5 = new \DOMXPath($domBs5);
                /** @var \DOMElement|null $mapRaw */
                $mapRaw = $xpathRaw->query('//*[@id="parcellocker_map_10"]')->item(0);
                /** @var \DOMElement|null $mapBs5 */
                $mapBs5 = $xpathBs5->query('//*[@id="parcellocker_map_10"]')->item(0);
                $assertTrue($mapRaw instanceof \DOMElement && $mapBs5 instanceof \DOMElement, "L10 ({$bs5LangTag}): Map container found in DOM");
                if ($mapRaw instanceof \DOMElement && $mapBs5 instanceof \DOMElement) {
                    $assertSame($trickyToken, $mapBs5->getAttribute('data-token'), "L10 ({$bs5LangTag}): GeoWidget token containing 'input' and 'label' is byte-identical after BS5 str_replace");
                    foreach (['data-method-id', 'data-sdk-base', 'data-token', 'data-language', 'data-config'] as $mapAttr) {
                        $assertSame($mapRaw->getAttribute($mapAttr), $mapBs5->getAttribute($mapAttr), "L10 ({$bs5LangTag}): Map attribute '{$mapAttr}' is byte-identical");
                    }
                }
            }

            // Ensure no visible text node gained ' class="'
            $xpathText = new \DOMXPath($domBs5);
            $textNodes = $xpathText->query('//text()');
            $corruptedText = false;
            if ($textNodes !== false) {
                foreach ($textNodes as $tn) {
                    if (str_contains((string) $tn->nodeValue, ' class="')) {
                        $corruptedText = true;
                        break;
                    }
                }
            }
            $assertSame(false, $corruptedText, "L10 ({$bs5LangTag} {$modeName}): No visible text node gained ' class=\"' from BS5 str_replace");
        }
    }
    if (is_array($enIni)) {
        vmText::$strings = $enIni;
    }

    // 10. plgVmSetOnTablePluginShipment & M1 auto-select across plugins
    [$plugin] = $resetEnv();
    $cart = new VirtueMartCart();
    $shipCounter = 0;
    $plugin->mockAutomaticSelectedReturn = null;
    $assertSame(null, $plugin->plgVmOnCheckAutomaticSelectedShipment($cart, [], $shipCounter), 'M1 (legacy hook): Returns null when not eligible');
    $assertSame(null, $plugin->plgVmOnCheckAutomaticSelected($cart, [], $shipCounter, 'payment'), 'Ignores non-shipment plugin type on auto-select check');
    $assertSame(null, $plugin->plgVmOnCheckAutomaticSelected($cart, [], $shipCounter, 'shipment'), 'M1 (modern hook): Returns null when parcel locker method is not eligible');
    $plugin->mockAutomaticSelectedReturn = [10];
    $assertSame([10], $plugin->plgVmOnCheckAutomaticSelected($cart, [], $shipCounter, 'shipment'), 'M1 (modern hook): Returns real eligible method IDs [10] instead of [0, 0]');
    $assertSame([10], $plugin->plgVmOnCheckAutomaticSelectedShipment($cart, [], $shipCounter), 'M1 (legacy hook): Returns real eligible method IDs [10] instead of 0');

    // M1: Simulate VM cart.php checkAutomaticSelectedPlug() with the parcel locker method ordered BEFORE and AFTER Courier (method 20), in both modern and legacy modes
    $simulateVmCheckAutoSelect = static function (array $pluginReturns, int $setAutomaticShipment): int {
        $nbPlugin = 0;
        $virtuemart_pluginmethod_id = 0;
        foreach ($pluginReturns as $return) {
            if ($return === null) {
                continue;
            }
            if (is_array($return)) {
                $nb = count($return);
                $nbPlugin += $nb;
                $method_id = $return;
            } else {
                $nbPlugin++;
                $method_id = [$return];
            }
            if ($method_id[0] === 0) {
                return 0;
            }
            if ($setAutomaticShipment > 0 && in_array($setAutomaticShipment, $method_id, true)) {
                return $setAutomaticShipment;
            }
            if ($nbPlugin === 1) {
                $virtuemart_pluginmethod_id = (int) $method_id[0];
            }
        }
        return $nbPlugin === 1 ? $virtuemart_pluginmethod_id : 0;
    };

    foreach ([false, true] as $legacyMode) {
        $paczReturn = $legacyMode
            ? $plugin->plgVmOnCheckAutomaticSelectedShipment($cart, [], $shipCounter)
            : $plugin->plgVmOnCheckAutomaticSelected($cart, [], $shipCounter, 'shipment');
        $courierReturn = [20];
        $modeLabel = $legacyMode ? 'checkAutomaticLegacy=1' : 'checkAutomaticLegacy=0';

        $selectedBefore = $simulateVmCheckAutoSelect([$paczReturn, $courierReturn], 20);
        $selectedAfter = $simulateVmCheckAutoSelect([$courierReturn, $paczReturn], 20);
        $assertSame(20, $selectedBefore, "M1 ({$modeLabel}): set_automatic_shipment=20 selects Courier when the parcel locker method runs BEFORE Courier");
        $assertSame(20, $selectedAfter, "M1 ({$modeLabel}): set_automatic_shipment=20 selects Courier when the parcel locker method runs AFTER Courier");
    }

    // M1: When the parcel locker method is selected (including sole-eligible auto-select), plgVmOnSelectedCalculatePriceShipment resets automaticSelectedShipment=false
    $cart->automaticSelectedShipment = true;
    $cartPricesArr = [];
    $cartPricesName = '';
    $assertSame(true, $plugin->plgVmOnSelectedCalculatePriceShipment($cart, $cartPricesArr, $cartPricesName), 'M1: plgVmOnSelectedCalculatePriceShipment returns true when selected');
    $assertSame(false, $cart->automaticSelectedShipment, 'M1: plgVmOnSelectedCalculatePriceShipment resets automaticSelectedShipment=false so BS3 templates never hide the selector');
    $saveData = [
        'shipment_element'    => 'parcellocker',
        'shipment_jplugin_id' => 5,
        'cost'                => '12, 50',
        'free_shipment'       => '199,99',
        'nbproducts_start'    => '2',
        'button_style'        => 'invalid-style',
        'button_css_class'    => '  btn  btn-warning <script>alert(1)</script> btn-warning ',
    ];
    $tbl = new stdClass();
    $assertTrue($plugin->plgVmSetOnTablePluginShipment($saveData, $tbl), 'plgVmSetOnTablePluginShipment succeeds');
    $assertSame('12.50', $saveData['cost'], 'plgVmSetOnTablePluginShipment normalizes comma/space cost');
    $assertSame(2, $saveData['nbproducts_start'], 'plgVmSetOnTablePluginShipment casts nbproducts_start to int');
    $assertSame(0, $saveData['nbproducts_stop'], 'plgVmSetOnTablePluginShipment defaults nbproducts_stop to 0');
    $assertSame('primary', $saveData['button_style'], 'plgVmSetOnTablePluginShipment normalizes invalid button_style to primary');
    $assertSame('btn btn-warning', $saveData['button_css_class'], 'plgVmSetOnTablePluginShipment sanitizes and deduplicates button_css_class');

    // H4: Localized numbers parsing, malformed rejection, and ambiguous single-separator rejection on save vs runtime fallback
    foreach ([
        '1.000,00'       => ['1000.00', 1000.0],
        '1,000.00'       => ['1000.00', 1000.0],
        '1.234.567,89'   => ['1234567.89', 1234567.89],
        '1 000,50'       => ['1000.50', 1000.5],
        "1\u{00A0}000,50" => ['1000.50', 1000.5],
        "1\u{202F}000,50" => ['1000.50', 1000.5],
        '12,50'          => ['12.50', 12.5],
        '12.5'           => ['12.5', 12.5],
        '1000'           => ['1000', 1000.0],
        '1.000.000'      => ['1000000', 1000000.0],
        '1,000,000'      => ['1000000', 1000000.0],
        // A leading zero cannot start a thousands group, so these are plain decimals (common for weights in kg)
        '0.250'          => ['0.250', 0.25],
        '0,500'          => ['0.500', 0.5],
        '-0.125'         => ['-0.125', -0.125],
    ] as $rawNum => [$expectedSaved, $expectedFloat]) {
        [$pNum, , , $mNum] = $resetEnv();
        $numSave = [
            'shipment_element'    => 'parcellocker',
            'shipment_jplugin_id' => 5,
            'free_shipment'       => $rawNum,
        ];
        $tblNum = new stdClass();
        $pNum->plgVmSetOnTablePluginShipment($numSave, $tblNum);
        $assertSame($expectedSaved, $numSave['free_shipment'], "H4: Save normalizes '{$rawNum}' to '{$expectedSaved}'");
        $assertSame([], TestTracker::$warnings, "H4: Valid localized number '{$rawNum}' emits no warning");

        $mNum->free_shipment = $rawNum;
        $pNum->convert($mNum);
        $assertSame($expectedFloat, $mNum->free_shipment, "H4: Runtime convert() parses '{$rawNum}' to {$expectedFloat}");
    }

    // H4: Malformed numbers rejected on save with vmWarn and cleared
    foreach (['1.2.3', '1.23,45', 'abc'] as $malformed) {
        [$pBad] = $resetEnv();
        $badSave = [
            'shipment_element'    => 'parcellocker',
            'shipment_jplugin_id' => 5,
            'cost'                => $malformed,
        ];
        $tblBad = new stdClass();
        $pBad->plgVmSetOnTablePluginShipment($badSave, $tblBad);
        $assertSame('', $badSave['cost'], "H4: Malformed '{$malformed}' cleared to empty string on save");
        $assertSame(1, count(TestTracker::$warnings), "H4: Malformed '{$malformed}' emits vmWarn on save");
    }

    // H4: Ambiguous single separator followed by 3 digits ("1.000", "1,000", "12,500") rejected on save, legacy fallback at runtime
    foreach ([
        '1.000'  => 1.0,
        '1,000'  => 1.0,
        '12,500' => 12.5,
    ] as $ambiguous => $legacyFloat) {
        [$pAmb, , , $mAmb] = $resetEnv();
        $ambSave = [
            'shipment_element'    => 'parcellocker',
            'shipment_jplugin_id' => 5,
            'free_shipment'       => $ambiguous,
        ];
        $tblAmb = new stdClass();
        $pAmb->plgVmSetOnTablePluginShipment($ambSave, $tblAmb);
        $assertSame('', $ambSave['free_shipment'], "H4: Ambiguous '{$ambiguous}' cleared to empty string on save");
        $assertSame(1, count(TestTracker::$warnings), "H4: Ambiguous '{$ambiguous}' emits vmWarn on save");

        TestTracker::$debugs = [];
        $mAmb->free_shipment = $ambiguous;
        $pAmb->convert($mAmb);
        $assertSame($legacyFloat, $mAmb->free_shipment, "H4: Already-stored ambiguous '{$ambiguous}' preserves legacy runtime float {$legacyFloat}");
        $assertTrue(count(TestTracker::$debugs) >= 1, "H4: Already-stored ambiguous '{$ambiguous}' logs vmdebug note at runtime");
    }

    // H4: Rejected input on an EXISTING method keeps the saved value instead of emptying the field
    // (an empty weight_stop / orderamount_stop removes the limit and an empty cost means free shipping).
    [$pKeep, , , $mKeep] = $resetEnv();
    $mKeep->weight_stop      = '25.000';   // already stored ambiguous value, read at runtime as 25 kg
    $mKeep->cost             = '12.50';
    $mKeep->orderamount_stop = '';
    $keepSave = [
        'shipment_element'             => 'parcellocker',
        'shipment_jplugin_id'          => 5,
        'virtuemart_shipmentmethod_id' => 10,
        'weight_stop'                  => '25.000',   // re-saved unchanged by the admin
        'cost'                         => '1.2.3',
        'orderamount_stop'             => '1,000',
        'free_shipment'                => '1.000,00',
    ];
    $tblKeep = new stdClass();
    $pKeep->plgVmSetOnTablePluginShipment($keepSave, $tblKeep);
    $assertSame('25.000', $keepSave['weight_stop'], 'H4: Rejected weight_stop keeps the saved value instead of removing the weight limit');
    $assertSame('12.50', $keepSave['cost'], 'H4: Rejected cost keeps the saved value instead of making shipping free');
    $assertSame('', $keepSave['orderamount_stop'], 'H4: Rejected orderamount_stop keeps the saved (empty) value');
    $assertSame('1000.00', $keepSave['free_shipment'], 'H4: Valid fields in the same save are still normalized');
    $assertSame(3, count(TestTracker::$warnings), 'H4: One vmWarn per rejected field');

    // H4: Rejected input on a NEW method (no ID yet) has no saved value to keep
    [$pNew] = $resetEnv();
    $newSave = [
        'shipment_element'             => 'parcellocker',
        'shipment_jplugin_id'          => 5,
        'virtuemart_shipmentmethod_id' => 0,
        'cost'                         => '1.000',
    ];
    $tblNew = new stdClass();
    $pNew->plgVmSetOnTablePluginShipment($newSave, $tblNew);
    $assertSame('', $newSave['cost'], 'H4: Rejected value on a new method is left empty');
    $assertSame(1, count(TestTracker::$warnings), 'H4: Rejected value on a new method emits vmWarn');

    // H5: Tailwind classes preserved verbatim, unsafe tokens rejected
    [$pTw] = $resetEnv();
    $twClasses = 'hover:bg-yellow-400 md:px-4 py-0.5 w-1/2 bg-[#ffcd00] !font-bold';
    $twSave = [
        'shipment_element'    => 'parcellocker',
        'shipment_jplugin_id' => 5,
        'button_css_class'    => $twClasses . ' "bad \'bad <bad >bad `bad ' . "bad\x07ctrl",
    ];
    $tblTw = new stdClass();
    $pTw->plgVmSetOnTablePluginShipment($twSave, $tblTw);
    $assertSame($twClasses, $twSave['button_css_class'], 'H5: Tailwind classes preserved verbatim and tokens with quotes/angle brackets/backticks/control chars rejected');

    // 10b. Admin config CSS injection scope & deduplication (external parcellocker-admin.css via WebAssetManager)
    [$plugin, $app] = $resetEnv();
    $htmlDoc = new \Joomla\CMS\Document\HtmlDocument();
    $app->document = $htmlDoc;
    $declData = [];
    $app->client = 'site';
    $app->input->setData(['option' => 'com_virtuemart', 'view' => 'shipmentmethod']);
    $assertTrue($plugin->plgVmDeclarePluginParamsShipmentVM3($declData), 'DeclarePluginParams succeeds on site client');
    $assertSame([], $htmlDoc->wa->styles, 'Does not register admin config CSS on site client');

    $app->client = 'administrator';
    $app->input->setData(['option' => 'com_virtuemart', 'view' => 'orders']);
    $plugin->plgVmDeclarePluginParamsShipmentVM3($declData);
    $assertSame([], $htmlDoc->wa->styles, 'Does not register admin config CSS on non-shipmentmethod admin view');

    $app->input->setData(['option' => 'com_virtuemart', 'view' => 'shipmentmethod']);
    $app->document = new \Joomla\CMS\Document\JsonDocument();
    $plugin->plgVmDeclarePluginParamsShipmentVM3($declData);
    $assertSame([], $htmlDoc->wa->styles, 'Does not register admin config CSS on non-HtmlDocument');

    $app->document = $htmlDoc;
    $plugin->plgVmDeclarePluginParamsShipmentVM3($declData);
    $plugin->plgVmDeclarePluginParamsShipmentVM3($declData);
    $assertSame(1, count($htmlDoc->wa->styles), 'Registers external admin config CSS once on administrator shipmentmethod view');
    $assertSame('plg_vmshipment_parcellocker/parcellocker-admin.css', $htmlDoc->wa->styles[0]['uri'] ?? '', 'Admin CSS asset URI points to plg_vmshipment_parcellocker/parcellocker-admin.css');
    $assertSame([], $htmlDoc->wa->inlineStyles, 'Zero inline <style> emitted for admin config view under CSP');
    $adminCss = (string) file_get_contents($admCssPath);
    $assertTrue(str_contains($adminCss, '#adminForm .control-field .control-input'), 'Admin CSS file widens .control-input');
    $assertTrue(str_contains($adminCss, '.chosen-container-multi'), 'Admin CSS file widens Chosen multi-select placeholder');

    // 11. Installer script (src/script.php), Manifest XML & language integrity checks (H3, M4, L1, L8d, L11, X1)
    $scriptPath = dirname(__DIR__) . '/src/script.php';
    $assertTrue(is_file($scriptPath), 'H3/L1: src/script.php exists');
    $scriptSource = (string) file_get_contents($scriptPath);
    $assertTrue(str_contains($scriptSource, 'implements InstallerScriptInterface'), 'H3: src/script.php uses the native Joomla 5 InstallerScriptInterface');

    [, $appInst, $dbInst] = $resetEnv();
    $provider = require $scriptPath;
    $assertTrue($provider instanceof \Joomla\DI\ServiceProviderInterface, 'H3: src/script.php returns a ServiceProviderInterface');
    $instContainer = new Container();
    $provider->register($instContainer);
    $installerScript = $instContainer->get(\Joomla\CMS\Installer\InstallerScriptInterface::class);
    $assertTrue($installerScript instanceof \Joomla\CMS\Installer\InstallerScriptInterface, 'H3: ServiceProvider registers InstallerScriptInterface');

    $adapter = new \Joomla\CMS\Installer\InstallerAdapter();
    $assertTrue($installerScript->preflight('install', $adapter), 'L1: preflight(install) passes on PHP >= 8.1');
    $assertTrue($installerScript->preflight('update', $adapter), 'L1: preflight(update) passes on PHP >= 8.1');
    $assertTrue($installerScript->install($adapter) && $installerScript->update($adapter) && $installerScript->uninstall($adapter), 'Installer lifecycle methods return true');

    // L1: Reject PHP < 8.1 on install/update, but allow uninstall
    $oldPhpInstaller = new \PlgVmshipmentParcellockerInstaller('8.0.99');
    $appInst->messages = [];
    $assertSame(false, $oldPhpInstaller->preflight('install', $adapter), 'L1: preflight(install) rejects PHP 8.0.99');
    $assertSame(1, count($appInst->messages), 'L1: preflight(install) enqueues error message on PHP < 8.1');
    $assertSame('error', $appInst->messages[0]['type'] ?? '', 'L1: Enqueued message has error type');
    $assertSame(false, $oldPhpInstaller->preflight('update', $adapter), 'L1: preflight(update) rejects PHP 8.0.99');
    $assertSame(true, $oldPhpInstaller->preflight('uninstall', $adapter), 'L1: preflight(uninstall) is allowed even on PHP < 8.1');

    // postflight() changes nothing: the plugin creates its own table, there is no earlier version to upgrade
    $assertTrue($installerScript->postflight('update', $adapter), 'postflight(update) returns true');
    $assertSame([], $dbInst->executedQueries, 'postflight(update) runs no SQL');
    $assertTrue(!is_file(dirname(__DIR__) . '/src/schema.php'), 'No schema-upgrade helper (src/schema.php) is shipped');

    $manifestPath = dirname(__DIR__) . '/src/parcellocker.xml';
    $xml = simplexml_load_file($manifestPath);
    $assertTrue($xml instanceof SimpleXMLElement, 'src/parcellocker.xml parses as valid XML');
    $assertSame('8.1', (string) ($xml->php_minimum ?? ''), 'Manifest declares php_minimum 8.1');
    $assertSame('script.php', (string) ($xml->scriptfile ?? ''), 'Manifest declares <scriptfile>script.php</scriptfile>');
    $assertSame('PLG_VMSHIPMENT_PARCELLOCKER', (string) ($xml->name ?? ''), 'Manifest uses language key for name');
    $assertSame('plg_vmshipment_parcellocker', (string) ($xml->media['destination'] ?? ''), 'Manifest declares media destination plg_vmshipment_parcellocker');

    $logoFieldDir = '';
    $logoFieldDefault = null;
    if ($xml instanceof SimpleXMLElement && isset($xml->vmconfig->fields->fieldset->field)) {
        foreach ($xml->vmconfig->fields->fieldset->field as $f) {
            if ((string) $f['name'] === 'shipment_logos') {
                $logoFieldDir = (string) $f['directory'];
                $logoFieldDefault = (string) $f['default'];
                break;
            }
        }
    }
    $assertSame('images/virtuemart/shipment', $logoFieldDir, 'Manifest shipment_logos points to VM4 images/virtuemart/shipment');
    $assertSame('', $logoFieldDefault, 'Manifest shipment_logos default is empty');

    $langFiles = [];
    if ($xml instanceof SimpleXMLElement && isset($xml->languages->language)) {
        $baseDir = dirname(__DIR__) . '/src/' . ((string) ($xml->languages['folder'] ?? 'language'));
        foreach ($xml->languages->language as $langEl) {
            $tag = (string) $langEl['tag'];
            $rel = (string) $langEl;
            $full = $baseDir . '/' . $rel;
            $assertTrue(is_file($full), "Language file exists: {$rel}");
            $parsed = is_file($full) ? parse_ini_file($full, false, INI_SCANNER_RAW) : false;
            $assertTrue(is_array($parsed), "Language file parses cleanly: {$rel}");
            if (is_array($parsed)) {
                $langFiles[$tag] = array_merge($langFiles[$tag] ?? [], $parsed);
            }
        }
    }

    $phpSource = (string) file_get_contents(dirname(__DIR__) . '/src/parcellocker.php');
    $xmlSource = (string) file_get_contents($manifestPath);

    // M4: Zero VMSHIPMENT_WEIGHT_* references anywhere in src/parcellocker.php or src/parcellocker.xml
    $assertSame(0, preg_match('/VMSHIPMENT_WEIGHT_/', $phpSource), 'M4: Zero VMSHIPMENT_WEIGHT_* references in src/parcellocker.php');
    $assertSame(0, preg_match('/VMSHIPMENT_WEIGHT_/', $xmlSource), 'M4: Zero VMSHIPMENT_WEIGHT_* references in src/parcellocker.xml');

    // Collect every language key from XML attributes (label, description, default on vmtitle) and <option> elements
    $xmlKeys = [];
    if ($xml instanceof SimpleXMLElement && isset($xml->vmconfig->fields->fieldset->field)) {
        foreach ($xml->vmconfig->fields->fieldset->field as $f) {
            foreach (['label', 'description', 'default'] as $attrName) {
                $val = trim((string) ($f[$attrName] ?? ''));
                if ($val !== '' && preg_match('/^[A-Z0-9_]+$/', $val) === 1 && str_contains($val, '_')) {
                    $xmlKeys[] = $val;
                }
            }
            if (isset($f->option)) {
                foreach ($f->option as $optEl) {
                    $optKey = trim((string) $optEl);
                    if ($optKey !== '') {
                        $xmlKeys[] = $optKey;
                    }
                }
            }
        }
    }

    preg_match_all('/(?:PLG_VMSHIPMENT_PARCELLOCKER(?:_[A-Z0-9_]+)?|VMSHIPMENT_PARCELLOCKER_[A-Z0-9_]+)/', $phpSource . "\n" . $xmlSource, $matches);
    $referencedKeys = array_unique(array_merge($matches[0], $xmlKeys));
    sort($referencedKeys);

    $manifestTags = array_keys($langFiles);
    sort($manifestTags);
    $expectedTags = PARCELLOCKER_LANGUAGES;
    sort($expectedTags);
    $assertSame($expectedTags, $manifestTags, 'Manifest declares exactly the shipped languages: ' . implode(', ', $expectedTags));

    foreach (PARCELLOCKER_LANGUAGES as $tag) {
        $assertTrue(isset($langFiles[$tag]), "Loaded language set for {$tag}");
        foreach ($referencedKeys as $key) {
            $assertTrue(
                isset($langFiles[$tag][$key]) && trim((string) $langFiles[$tag][$key]) !== '',
                "Key {$key} present and non-empty in {$tag}"
            );
        }
        // L11: Token description and sandbox description both name manager.paczkomaty.pl consistently
        $assertTrue(
            str_contains((string) ($langFiles[$tag]['VMSHIPMENT_PARCELLOCKER_INPOST_TOKEN_DESC'] ?? ''), 'manager.paczkomaty.pl')
            && !str_contains((string) ($langFiles[$tag]['VMSHIPMENT_PARCELLOCKER_INPOST_TOKEN_DESC'] ?? ''), 'shipx.inpost.pl'),
            "L11 ({$tag}): INPOST_TOKEN_DESC names manager.paczkomaty.pl consistently"
        );
    }

    echo sprintf("Assertions passed: %d\n", $passes);
    if ($failures !== []) {
        fwrite(STDERR, implode("\n", $failures) . "\n");
        exit(1);
    }

    echo "All tests passed.\n";
    exit(0);
}
