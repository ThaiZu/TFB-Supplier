<?php
namespace App\Supplier\app\Http\Controllers\Me;

use App\Supplier\app\Http\Controllers\Controller;
use App\Supplier\app\Services\Me\OrderConfigService;
use App\Supplier\core\Support\Route;

class OrderConfigController extends Controller
{
    public function __construct(
        private OrderConfigService $orderConfigService
    ) {}

    #[Route('GET', '/me/order-config')]
    public function index(): void
    {
        $data['config'] = $this->orderConfigService->getConfig();
        if (in_array($_GET['saved'] ?? null, ['0', '1'], true)) {
            $data['saved'] = $_GET['saved'] === '1';
        }
        $this->view('me/order-config', $data);
    }

    #[Route('POST', '/me/order-config')]
    public function save(): void
    {
        $saved = $this->orderConfigService->saveConfig($_POST);

        // A refresh must only read settings, never repeat a stale PUT.
        header('Location: ' . ROOT . '/me/order-config?saved=' . (int) $saved, true, 303);
    }
}
