<?php declare(strict_types=1);

// Run the actual plugin controller/service with in-memory collaborators.
// This does not boot Shopware, use a database, contact a PSP, or send webhooks.
namespace Regression {
    class Record {
        public function __construct(public array $values = []) {}
        public function __call(string $name, array $args) { $key = lcfirst(substr($name, 3)); return $this->values[$key] ?? null; }
    }
    class Collection extends \ArrayObject { public function first() { return $this[0] ?? null; } public function clear(): void { $this->exchangeArray([]); } }
    class Price {
        public function __construct(private float $value = 0) {}
        public function getUnitPrice() { return 10; } public function getTotalPrice() { return $this->value; }
        public function getPositionPrice() { return $this->value; } public function getNetPrice() { return $this->value; }
        public function getCalculatedTaxes() { return new class { public function getAmount() { return 0; } }; }
    }
}
namespace Shopware\Core\Framework {
    class Context { public function getSource() { return new \stdClass(); } }
}
namespace Shopware\Core\Framework\DataAbstractionLayer {
    class Entity {}
    trait EntityIdTrait { protected string $id; public function getId(): string { return $this->id; } public function setId(string $id): void { $this->id = $id; } }
    class EntityRepository {
        public array $items = []; public int $creates = 0;
        public function __construct(private ?string $entityClass = null) {}
        public function search($criteria, $context) {
            $items = $criteria->ids ? array_intersect_key($this->items, array_flip($criteria->ids)) : $this->items;
            foreach ($criteria->filters as $filter) {
                if ($filter instanceof \Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter) {
                    $getter = 'get' . ucfirst($filter->field);
                    $items = array_filter($items, fn ($item) => $item->$getter() === $filter->value);
                }
            }
            return new class(array_values($items)) extends \Regression\Collection { public function getElements() { return $this->getArrayCopy(); } };
        }
        public function create(array $rows, $context): void {
            foreach ($rows as $row) { $this->creates++; $this->items[$row['id']] = new ($this->entityClass)(); }
            $this->update($rows, $context);
        }
        public function update(array $rows, $context): void {
            foreach ($rows as $row) foreach ($row as $key => $value) {
                $setter = 'set' . ucfirst($key); $this->items[$row['id']]->$setter($value);
            }
        }
    }
}
namespace Shopware\Core\Framework\DataAbstractionLayer\Search {
    class Criteria {
        public array $filters = []; public function __construct(public array $ids = []) {}
        public function addFilter($filter) { $this->filters[] = $filter; return $this; }
        public function setLimit($limit) { return $this; } public function addAssociation($name) { return $this; }
    }
}
namespace Shopware\Core\Framework\DataAbstractionLayer\Search\Filter {
    class EqualsFilter { public function __construct(public string $field, public mixed $value) {} }
    class ContainsFilter { public function __construct(...$args) {} }
    class MultiFilter { public const CONNECTION_AND = 'AND'; public function __construct(...$args) {} }
}
namespace Shopware\Core\Framework\Uuid { class Uuid { public static function randomHex(): string { return bin2hex(random_bytes(16)); } } }
namespace Shopware\Core\Framework\Struct { class ArrayStruct { public function __construct(public array $data) {} } }
namespace Shopware\Core\Checkout\Cart\LineItem {
    class LineItem {
        public const PRODUCT_LINE_ITEM_TYPE = 'product';
        public function __construct(private string $id, $type, private string $reference, private int $quantity) {}
        public function setStackable($value) {} public function setRemovable($value) {}
        public function getId() { return $this->id; } public function getReferencedId() { return $this->reference; }
        public function getQuantity() { return $this->quantity; } public function getPrice() { return new \Regression\Price(10 * $this->quantity); }
    }
}
namespace Shopware\Core\Checkout\Cart {
    class Cart {
        private \Regression\Collection $items;
        public function __construct(private string $token) { $this->items = new \Regression\Collection(); }
        public function getToken(): string { return $this->token; } public function getLineItems() { return $this->items; }
        public function add($item) { $this->items[] = $item; } public function addExtension(...$args) {}
        public function getPrice() { return new \Regression\Price(array_sum(array_map(fn ($item) => $item->getPrice()->getTotalPrice(), $this->items->getArrayCopy()))); }
        public function getShippingCosts() { return new \Regression\Price(); }
    }
}
namespace Shopware\Core\Checkout\Cart\SalesChannel {
    class CartService {
        public array $carts = [];
        public function getCart($token, $context) { return $this->carts[$token] ??= new \Shopware\Core\Checkout\Cart\Cart($token); }
        public function add($cart, $item, $context) { $cart->add($item); return $cart; }
        public function recalculate($cart, $context) { return $cart; }
    }
}
namespace Shopware\Core\Checkout\Cart\Order {
    class OrderConverter {}
    class OrderPersister { public int $calls = 0; public function persist($cart, $context) { return 'order-' . ++$this->calls; } }
}
namespace Shopware\Core\Checkout\Payment\Cart\PaymentHandler {
    class PaymentHandlerRegistry { public function getPaymentMethodHandler(...$args) { return new \stdClass(); } }
}
namespace Shopware\Core\System\SystemConfig { class SystemConfigService {} }
namespace Shopware\Core\System\SalesChannel {
    class SalesChannelContext {
        public function getContext() { return new \Shopware\Core\Framework\Context(); }
        public function getSalesChannel() { return new \Regression\Record(['id' => 'channel', 'domains' => new \Regression\Collection([new \Regression\Record(['url' => 'https://test.invalid'])])]); }
        public function getCurrency() { return new \Regression\Record(['isoCode' => 'EUR']); }
        public function getShippingMethod() { return new \Regression\Record(['id' => 'shipping']); }
        public function getPaymentMethod() { return new \Regression\Record(['id' => 'paypal']); }
    }
}
namespace Shopware\Core\System\SalesChannel\Context {
    class CachedSalesChannelContextFactory { public function create(...$args) { return new \Shopware\Core\System\SalesChannel\SalesChannelContext(); } }
}
namespace Symfony\Bundle\FrameworkBundle\Controller { class AbstractController {} }
namespace Symfony\Component\HttpFoundation {
    class JsonResponse { public function __construct(public array $data, public int $status = 200, public array $headers = []) {} }
    class Request {
        public object $headers;
        public function __construct(private array $body = []) { $this->headers = new class { public function get($name, $default = null) { return $default; } }; }
        public function getContent() { return json_encode($this->body); }
    }
}
namespace Regression {
    use Acp\ShopwarePlugin\Controller\CheckoutSessionController;
    use Acp\ShopwarePlugin\Core\Content\CheckoutSession\CheckoutSessionEntity;
    use Acp\ShopwarePlugin\Core\Content\ExternalToken\ExternalTokenEntity;
    use Acp\ShopwarePlugin\Service\CheckoutSessionService;
    use Acp\ShopwarePlugin\Service\PaymentTokenService;
    use Shopware\Core\Framework\Context;
    use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
    use Symfony\Component\HttpFoundation\Request;

    $src = getenv('ACP_REGRESSION_SOURCE') ?: dirname(__DIR__, 2) . '/shopware-acp-plugin/src/';
    foreach (['Core/Content/CheckoutSession/CheckoutSessionEntity.php', 'Core/Content/ExternalToken/ExternalTokenEntity.php',
        'Service/PaymentTokenService.php', 'Service/WebhookService.php', 'Service/AcpComplianceService.php',
        'Service/CheckoutSessionService.php', 'Controller/CheckoutSessionController.php'] as $file) require $src . $file;

    class Compliance extends \Acp\ShopwarePlugin\Service\AcpComplianceService {
        public function __construct() {}
        public function validateRequest(Request $request, Context $context): ?\Symfony\Component\HttpFoundation\JsonResponse { return null; }
        public function validateApiVersion(Request $request): ?\Symfony\Component\HttpFoundation\JsonResponse { return null; }
        public function storeIdempotencyResponse(Request $request, array $response, int $statusCode, Context $context): void {}
        public function addPaymentProviderInfo(array $response, string $provider = 'stripe'): array { return $response; }
    }
    class Webhooks extends \Acp\ShopwarePlugin\Service\WebhookService {
        public array $sent = []; public function __construct() {}
        public function sendOrderCreateWebhook(string $checkoutSessionId, string $orderId, string $permalinkUrl, Context $context): void { $this->sent[] = [$checkoutSessionId, $orderId]; }
    }
    class Service extends CheckoutSessionService {
        public ?string $captureResult = null; public int $captures = 0;
        protected function capturePayment(string $orderId, $externalToken, \Shopware\Core\System\SalesChannel\SalesChannelContext $context): string {
            $this->captures++; return $this->captureResult ?? parent::capturePayment($orderId, $externalToken, $context);
        }
    }
    function expect(bool $condition, string $message): void { if (!$condition) throw new \RuntimeException($message); }
    function fixture(?string $capture = 'captured', string $provider = 'stripe'): array {
        $sessions = new EntityRepository(CheckoutSessionEntity::class); $tokens = new EntityRepository(ExternalTokenEntity::class);
        $products = new EntityRepository(); $products->items['sku'] = new Record(['id' => 'product', 'productNumber' => 'sku']);
        $channels = new EntityRepository(); $channels->items['channel'] = new Record(['id' => 'channel', 'active' => true]);
        $methods = new EntityRepository(); $orders = new EntityRepository(); $orders->items['order-1'] = new Record(['id' => 'order-1']);
        $cart = new \Shopware\Core\Checkout\Cart\SalesChannel\CartService(); $persister = new \Shopware\Core\Checkout\Cart\Order\OrderPersister();
        $config = new \Shopware\Core\System\SystemConfig\SystemConfigService(); $payment = new PaymentTokenService($tokens, $methods, $config); $hooks = new Webhooks();
        $service = new Service($cart, $products, new \Shopware\Core\Checkout\Cart\Order\OrderConverter(), $persister,
            $methods, new EntityRepository(), $channels, new \Shopware\Core\System\SalesChannel\Context\CachedSalesChannelContextFactory(),
            $config, new EntityRepository(), new EntityRepository(), $sessions, $payment, $orders, $hooks,
            new \Shopware\Core\Checkout\Payment\Cart\PaymentHandler\PaymentHandlerRegistry());
        $service->captureResult = $capture;
        $controller = new CheckoutSessionController($service, $sessions, new Compliance(), $payment); $context = new Context();
        $created = $controller->create(new Request(['items' => [['id' => 'sku', 'quantity' => 1]]]), $context);
        expect($created->status === 201, 'session creation: ' . json_encode($created->data));
        $id = $created->data['id']; $token = new ExternalTokenEntity(); $token->setId('token'); $token->setExternalToken('psp-token');
        $token->setProvider($provider); $token->setCheckoutSessionId($id); $tokens->items['token'] = $token;
        return compact('controller', 'service', 'sessions', 'tokens', 'persister', 'hooks', 'context', 'id');
    }
    function complete(array $f) { return $f['controller']->complete($f['id'], new Request(['payment_data' => ['token' => 'token']]), $f['context']); }
    $tests = [
        'same persisted ID through create/retrieve/update/complete' => function () {
            $f = fixture(); extract($f); expect($sessions->creates === 1, 'create must not duplicate sessions');
            expect($id !== $sessions->items[$id]->getCartToken(), 'session ID must differ from cart token');
            expect($controller->retrieve($id, new Request(), $context)->data['id'] === $id, 'retrieve ID');
            $updated = $controller->update($id, new Request(['items' => [['id' => 'sku', 'quantity' => 3]]]), $context);
            expect($updated->data['id'] === $id && $updated->data['line_items'][0]['item']['quantity'] === 3, 'update actual cart and ID');
            $done = complete($f); expect($done->data['id'] === $id && $done->data['order']['checkout_session_id'] === $id, 'completion IDs');
            expect($done->data['status'] === 'completed' && $sessions->items[$id]->getPaymentStatus() === 'captured', 'capture and persisted state');
            expect($hooks->sent === [[$id, 'order-1']], 'paid webhook must use session ID');
        },
        'cancel uses the same ID without creating an order' => function () {
            $f = fixture(); $r = $f['controller']->cancel($f['id'], new Request(), $f['context']);
            expect($r->data['id'] === $f['id'] && $r->data['status'] === 'canceled', 'cancel response');
            expect($f['persister']->calls === 0, 'cancellation created an order');
        },
        'pending capture remains pending and repeated completion reuses its order' => function () {
            $f = fixture('pending'); $first = complete($f); $again = complete($f);
            expect($first->data['status'] === 'in_progress' && $first->data['payment_status'] === 'pending', 'pending marked completed');
            expect(!isset($first->data['order']) && $again->data === $first->data, 'pending response must not expose a paid order');
            expect($f['persister']->calls === 1 && $f['service']->captures === 1 && !$f['hooks']->sent, 'pending repeated side effects');
            expect($f['tokens']->items['token']->isUsed(), 'pending token must remain reserved');
        },
        'failed capture remains retryable and reuses the order' => function () {
            $f = fixture('failed'); $failed = complete($f);
            expect($failed->data['status'] === 'ready_for_payment' && $failed->data['payment_status'] === 'failed', 'failed marked completed');
            expect(!isset($failed->data['order']) && !$f['hooks']->sent && !$f['tokens']->items['token']->isUsed(), 'failed capture side effects');
            $f['service']->captureResult = 'captured'; $done = complete($f);
            expect($done->data['status'] === 'completed' && $f['persister']->calls === 1, 'retry created another order');
        },
        'pending order cannot be edited or canceled as an empty session' => function () {
            $f = fixture('pending'); complete($f);
            expect($f['controller']->update($f['id'], new Request(['items' => []]), $f['context'])->status >= 400, 'pending edit accepted');
            expect($f['controller']->cancel($f['id'], new Request(), $f['context'])->status >= 400, 'pending cancel accepted');
        },
        'PayPal handler presence does not claim capture' => function () {
            $f = fixture(null, 'paypal'); $r = complete($f);
            expect($r->data['payment_status'] === 'pending' && $r->data['status'] !== 'completed', 'PayPal placeholder claimed capture');
        },
        'payment token bound to another session is rejected before creating an order' => function () {
            $f = fixture(); $f['tokens']->items['token']->setCheckoutSessionId('other'); $r = complete($f);
            expect($r->status >= 400 && $f['persister']->calls === 0, 'foreign token created an order');
        },
        'controller container definition injects the payment-token service' => function () use ($src) {
            $xml = simplexml_load_file($src . 'Resources/config/services.xml'); $xml->registerXPathNamespace('s', 'http://symfony.com/schema/dic/services');
            $args = $xml->xpath('//s:service[@id="Acp\\ShopwarePlugin\\Controller\\CheckoutSessionController"]/s:argument');
            expect(count($args) === 4 && (string) $args[3]['id'] === PaymentTokenService::class, 'controller token service missing from container');
        },
    ];
    $failures = 0;
    foreach ($tests as $name => $run) { try { $run(); echo "PASS $name\n"; } catch (\Throwable $e) { $failures++; echo "FAIL $name: {$e->getMessage()}\n"; } }
    echo count($tests) . " tests, $failures failed\n"; exit($failures ? 1 : 0);
}
