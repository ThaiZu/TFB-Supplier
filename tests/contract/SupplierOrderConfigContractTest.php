<?php
declare(strict_types=1);

use App\Supplier\app\Repositories\Me\SupplierOrderConfigRepository;
use App\Supplier\app\Services\Me\OrderConfigService;
use App\Supplier\core\Http\ApiClient;
use App\Supplier\core\Support\GlobalRegistry;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

require __DIR__ . '/../../vendor/autoload.php';

function checkOrderSetting(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$client = new class extends ApiClient {
    public array $writes = [];
    public array $config = ['min_order_value' => 80, 'currency_code' => 'EUR', 'tiers' => []];
    public bool $ok = true;

    public function __construct() {}
    public function get($endpoint, $decode_json = true)
    {
        checkOrderSetting($endpoint === '/material-suppliers/7/order-config', 'Wrong supplier on GET');
        return ['success' => $this->ok, 'data' => $this->ok ? $this->config : []];
    }
    public function put($endpoint, $data)
    {
        checkOrderSetting($endpoint === '/material-suppliers/7/order-config', 'Wrong supplier on PUT');
        $this->writes[] = $data;
        return ['code' => $this->ok ? 204 : 422, 'success' => $this->ok, 'data' => []];
    }
};

GlobalRegistry::set('user', ['supplier_id' => 7]);
$service = new OrderConfigService(new SupplierOrderConfigRepository($client));
checkOrderSetting($service->getConfig()['max_deliveries_per_order'] === 1, 'Default when field is absent');
$legacy = [
    'min_order_value' => '80', 'currency_code' => 'eur',
    'tier_1_min' => '0', 'tier_1_max' => '100', 'tier_1_fee' => '9.95',
    'tier_3_min' => '100', 'tier_3_max' => '', 'tier_3_fee' => '0',
];
checkOrderSetting($service->saveConfig($legacy), 'Old form should still work');
checkOrderSetting(!isset($client->writes[0]['max_deliveries_per_order']), 'Old form must preserve saved limit');
checkOrderSetting($service->saveConfig($legacy + ['max_deliveries_per_order' => '2', 'id_supplier' => 8]), 'HTTP 204');
checkOrderSetting($client->writes[1] === ['max_deliveries_per_order' => 2] + $client->writes[0], 'Only integer limit should change');
checkOrderSetting(array_column($client->writes[1]['tiers'], 'tier_order') === [1, 3], 'Non-consecutive price tiers');
foreach (['2.0', '2x', '3', '0', '', [], null, true] as $value) {
    checkOrderSetting(!$service->saveConfig(['max_deliveries_per_order' => $value]), 'Invalid limit');
}
checkOrderSetting(count($client->writes) === 2, 'Unexpected API call on invalid form');
$client->ok = false;
checkOrderSetting(!$service->saveConfig($legacy), 'Failed API write reported as success');
checkOrderSetting($service->getConfig() === null, 'Failed GET must not populate the form with defaults');
$client->ok = true;
$client->config = $client->writes[1];

$root = dirname(__DIR__, 2) . '/src';
$twig = new Environment(new FilesystemLoader($root . '/app/Views'));
foreach (['pl', 'en', 'fr', 'nl', 'it'] as $lang) {
    $labels = json_decode(file_get_contents("$root/core/I18n/translations/page/$lang/me.json"), true, 512, JSON_THROW_ON_ERROR);
    $html = $twig->render('me/order-config.twig', ['config' => $service->getConfig(), 'translations' => $labels, 'saved' => true]);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    $xpath = new DOMXPath($dom);
    $options = $xpath->query('//select[@name="max_deliveries_per_order"]/option');
    checkOrderSetting($options->length === 2 && $options[1]->hasAttribute('selected'), "$lang selected option");
    checkOrderSetting(trim($options[1]->textContent) === $labels['order_config_two_deliveries'], "$lang translation");
    checkOrderSetting($xpath->evaluate('string(//input[@name="tier_1_fee"]/@value)') === '9.95', "$lang first fee");
    checkOrderSetting($xpath->evaluate('string(//input[@name="tier_3_fee"]/@value)') === '0', "$lang free shipping");
    checkOrderSetting(str_contains($html, $labels['order_config_saved']), "$lang save message");
    $failed = $twig->render('me/order-config.twig', ['config' => null, 'translations' => $labels]);
    checkOrderSetting(!str_contains($failed, 'id="orderConfigForm"') && str_contains($failed, $labels['order_config_load_failed']), "$lang load error");
}
echo "OK order config, legacy form, HTTP outcomes, validation, five locales and tier numbering\n";
