<?php
namespace App\Supplier\app\Repositories\Me;

use App\Supplier\core\Http\ApiClient;

class SupplierOrderConfigRepository
{
    public function __construct(
        private ApiClient $apiClient
    ) {}

    public function getOrderConfig(int $supplierId): ?array
    {
        $response = $this->apiClient->get("/material-suppliers/{$supplierId}/order-config");
        $config = $response['data'] ?? null;
        if (empty($response['success']) || !is_array($config)
            || !isset($config['min_order_value'], $config['currency_code'], $config['tiers'])) {
            return null;
        }

        // A successful response from an earlier API may omit the new setting.
        return $config + ['max_deliveries_per_order' => 1];
    }

    public function saveOrderConfig(int $supplierId, array $data): bool
    {
        $response = $this->apiClient->put("/material-suppliers/{$supplierId}/order-config", $data);
        return $response['success'] ?? false;
    }
}

