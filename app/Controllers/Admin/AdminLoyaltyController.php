<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AuditLogModel;
use App\Models\BatchModel;
use App\Models\ProductCodeModel;
use App\Models\ProductModel;
use App\Models\RedemptionModel;
use App\Models\RewardModel;
use App\Services\BatchCodeService;
use App\Services\QrCodeSvgService;
use App\Services\RewardService;

/**
 * Handles Phase 4 Admin CRUD and operations:
 * Products, Batches, Product Codes, Audited CSV/QR Export, Rewards, and Redemptions.
 */
final class AdminLoyaltyController
{
    private ProductModel $products;
    private BatchModel $batches;
    private ProductCodeModel $codes;
    private RewardModel $rewards;
    private RedemptionModel $redemptions;
    private BatchCodeService $batchCodes;
    private QrCodeSvgService $qrSvg;
    private RewardService $rewardService;
    private AuditLogModel $audit;

    public function __construct(
        ProductModel $products,
        BatchModel $batches,
        ProductCodeModel $codes,
        RewardModel $rewards,
        RedemptionModel $redemptions,
        BatchCodeService $batchCodes,
        QrCodeSvgService $qrSvg,
        RewardService $rewardService,
        AuditLogModel $audit
    ) {
        $this->products = $products;
        $this->batches = $batches;
        $this->codes = $codes;
        $this->rewards = $rewards;
        $this->redemptions = $redemptions;
        $this->batchCodes = $batchCodes;
        $this->qrSvg = $qrSvg;
        $this->rewardService = $rewardService;
        $this->audit = $audit;
    }

    public function products(Request $request): void
    {
        View::render('admin/products.php', 'admin_layout.php', [
            'pageTitle' => 'Products Management',
            'pageSubtitle' => 'Configure factory-manufactured SKUs and base claim points',
            'activeNav' => 'products',
            'products' => $this->products->allWithStats(),
        ]);
    }

    public function saveProduct(Request $request): void
    {
        $id = (int)$request->post('product_id', '0');
        $sku = strtoupper($request->post('sku'));
        $name = $request->post('name');
        $category = $request->post('category');
        $description = $request->post('description');
        $basePoints = (int)$request->post('base_points', '0');
        $isActive = $request->post('is_active', '1') === '1';

        if ($sku === '' || mb_strlen($sku) > 64 || $name === '' || $category === '' || $basePoints < 1) {
            Session::flash('error', 'Please provide a valid SKU, product name, category, and positive base points.');
            Response::redirect('index.php?page=admin/products');
            return;
        }

        if ($this->products->skuExists($sku, $id > 0 ? $id : null)) {
            Session::flash('error', 'A product with that SKU already exists.');
            Response::redirect('index.php?page=admin/products');
            return;
        }

        $adminId = (int)(Session::user()['id'] ?? 0);
        if ($id > 0) {
            $this->products->update($id, $sku, $name, $category, $description, $basePoints, $isActive);
            $this->audit->record($adminId, 'admin', 'product.update', 'products', $id, ['sku' => $sku], $request->ipHash());
            Session::flash('success', "Product {$sku} updated.");
        } else {
            $newId = $this->products->create($sku, $name, $category, $description, $basePoints, $isActive);
            $this->audit->record($adminId, 'admin', 'product.create', 'products', $newId, ['sku' => $sku], $request->ipHash());
            Session::flash('success', "Product {$sku} created.");
        }

        Response::redirect('index.php?page=admin/products');
    }

    public function batches(Request $request): void
    {
        View::render('admin/batches.php', 'admin_layout.php', [
            'pageTitle' => 'Product Batches Management',
            'pageSubtitle' => 'Track factory production runs, expiry dates, and recalls',
            'activeNav' => 'products',
            'batches' => $this->batches->allWithProductAndStats(),
            'products' => $this->products->allActive(),
        ]);
    }

    public function createBatch(Request $request): void
    {
        $productId = (int)$request->post('product_id', '0');
        $batchCode = strtoupper($request->post('batch_code'));
        $mfg = $request->post('manufactured_at');
        $exp = $request->post('expires_at');
        $qty = (int)$request->post('quantity_planned', '0');
        $line = $request->post('factory_line');
        $status = $request->post('status', 'active');
        $notes = $request->post('notes');

        if (!in_array($status, ['active', 'inactive', 'recalled', 'exhausted'], true)) {
            $status = 'active';
        }
        if ($productId < 1 || $this->products->findById($productId) === null || $batchCode === '' || $mfg === '' || $qty < 1) {
            Session::flash('error', 'Please select a valid product and provide a batch code, manufactured date, and quantity.');
            Response::redirect('index.php?page=admin/batches');
            return;
        }
        if ($this->batches->batchCodeExists($batchCode)) {
            Session::flash('error', 'A production batch with that batch code already exists.');
            Response::redirect('index.php?page=admin/batches');
            return;
        }

        $adminId = (int)(Session::user()['id'] ?? 0);
        $newId = $this->batches->create($productId, $batchCode, $mfg, $exp, $qty, $line, $status, $notes, $adminId);
        $this->audit->record($adminId, 'admin', 'batch.create', 'product_batches', $newId, ['batch_code' => $batchCode], $request->ipHash());
        Session::flash('success', "Batch {$batchCode} created.");
        Response::redirect('index.php?page=admin/batches');
    }

    public function updateBatchStatus(Request $request): void
    {
        $batchId = (int)$request->post('batch_id', '0');
        $status = $request->post('status', '');
        if ($batchId < 1 || !in_array($status, ['active', 'inactive', 'recalled', 'exhausted'], true)) {
            Session::flash('error', 'Invalid batch status update request.');
            Response::redirect('index.php?page=admin/batches');
            return;
        }
        $batch = $this->batches->findById($batchId);
        if ($batch === null) {
            Session::flash('error', 'Batch not found.');
            Response::redirect('index.php?page=admin/batches');
            return;
        }

        $this->batches->updateStatus($batchId, $status);
        $adminId = (int)(Session::user()['id'] ?? 0);
        $this->audit->record(
            $adminId,
            'admin',
            'batch.status_' . $status,
            'product_batches',
            $batchId,
            ['batch_code' => $batch['batch_code'], 'status' => $status],
            $request->ipHash()
        );
        Session::flash('success', "Batch {$batch['batch_code']} status updated to {$status}.");
        Response::redirect('index.php?page=admin/batches');
    }

    public function codes(Request $request): void
    {
        $batchId = (int)($request->query('batch_id') ?? '0');
        $status = $request->query('status') ?? 'all';

        View::render('admin/codes.php', 'admin_layout.php', [
            'pageTitle' => 'Product-Code Generation & Management',
            'pageSubtitle' => 'HMAC-SHA-256 lookup + AES-256-GCM recoverable packaging codes',
            'activeNav' => 'codes',
            'activeBatches' => $this->batches->allActive(),
            'codes' => $this->codes->listRecent(100, $batchId > 0 ? $batchId : null, $status),
            'selectedBatchId' => $batchId,
        ]);
    }

    public function generateCodes(Request $request): void
    {
        $batchId = (int)$request->post('batch_id', '0');
        $qty = (int)$request->post('quantity', '0');
        $adminId = (int)(Session::user()['id'] ?? 0);

        $res = $this->batchCodes->generateForBatch($batchId, $qty, $adminId, $request->ipHash());
        if (!$res['ok']) {
            Session::flash('error', $res['error'] ?? 'Code generation failed.');
        } else {
            Session::flash(
                'success',
                "Generated {$res['count']} encrypted codes ({$res['first_serial']} to {$res['last_serial']})."
            );
        }
        Response::redirect('index.php?page=admin/codes&batch_id=' . $batchId);
    }

    public function toggleCodeBlock(Request $request): void
    {
        $codeId = (int)$request->post('code_id', '0');
        $block = $request->post('action_mode', 'block') === 'block';
        $adminId = (int)(Session::user()['id'] ?? 0);

        $res = $this->batchCodes->setBlockStatus($codeId, $block, $adminId, $request->ipHash());
        if (!$res['ok']) {
            Session::flash('error', $res['error'] ?? 'Unable to update code status.');
        } else {
            Session::flash('success', $block ? 'Code blocked.' : 'Code unblocked.');
        }
        Response::redirect('index.php?page=admin/codes');
    }

    public function codesExport(Request $request): void
    {
        $batches = $this->batches->allWithProductAndStats();
        $batchId = (int)($request->query('batch_id') ?? ($batches[0]['id'] ?? 0));
        $previewRows = $_SESSION['_qr_reprint_rows'] ?? [];
        unset($_SESSION['_qr_reprint_rows']);

        View::render('admin/codes_export.php', 'admin_layout.php', [
            'pageTitle' => 'CSV Export & Print QR Sheet',
            'pageSubtitle' => 'Audited factory printing and real scannable QR label generation',
            'activeNav' => 'codes',
            'batches' => $batches,
            'selectedBatchId' => $batchId,
            'qrRows' => $previewRows,
            'qrSvg' => $this->qrSvg,
        ]);
    }

    public function handleExportOrReprint(Request $request): void
    {
        $batchId = (int)$request->post('batch_id', '0');
        $reason = $request->post('reason');
        $skip = $request->post('skip_redeemed', '1') === '1';
        $limit = max(1, min(200, (int)$request->post('limit', '24')));
        $mode = $request->post('export_mode', 'qr_sheet');
        $adminId = (int)(Session::user()['id'] ?? 0);

        $res = $this->batchCodes->prepareExportOrReprint(
            $batchId,
            $skip,
            $limit,
            $adminId,
            $reason,
            $mode === 'csv' ? 'export' : 'reprint',
            $request->ipHash()
        );

        if (!$res['ok']) {
            Session::flash('error', $res['error'] ?? 'Export failed.');
            Response::redirect('index.php?page=admin/codes-export&batch_id=' . $batchId);
            return;
        }

        if ($mode === 'csv') {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="truereward-batch-' . $batchId . '-codes.csv"');
            $out = fopen('php://output', 'w');
            if ($out !== false) {
                fputcsv($out, ['serial_number', 'batch_code', 'product_sku', 'verification_code', 'status']);
                foreach ($res['rows'] as $row) {
                    fputcsv($out, [
                        Response::csvCell((string)$row['serial_number']),
                        Response::csvCell((string)$row['batch_code']),
                        Response::csvCell((string)$row['sku']),
                        Response::csvCell((string)$row['verification_code']),
                        Response::csvCell((string)$row['status']),
                    ]);
                }
                fclose($out);
            }
            exit;
        }

        $_SESSION['_qr_reprint_rows'] = $res['rows'];
        Session::flash('success', 'Prepared ' . count($res['rows']) . ' real scannable QR labels and recorded reprint audit log.');
        Response::redirect('index.php?page=admin/codes-export&batch_id=' . $batchId);
    }

    public function rewards(Request $request): void
    {
        View::render('admin/rewards.php', 'admin_layout.php', [
            'pageTitle' => 'Rewards Management',
            'pageSubtitle' => 'Manage reward inventory, points costs, and tier eligibility',
            'activeNav' => 'rewards',
            'rewards' => $this->rewards->allAdmin(),
        ]);
    }

    public function saveReward(Request $request): void
    {
        $id = (int)$request->post('reward_id', '0');
        $name = $request->post('name');
        $category = $request->post('category', 'Merchandise');
        $description = $request->post('description');
        $cost = (int)$request->post('points_cost', '0');
        $stock = max(0, (int)$request->post('stock_quantity', '0'));
        $minTierId = (int)$request->post('min_tier_id', '1');
        $isActive = $request->post('is_active', '1') === '1';

        if ($name === '' || $cost < 1) {
            Session::flash('error', 'Please enter a valid reward title and positive points cost.');
            Response::redirect('index.php?page=admin/rewards');
            return;
        }

        $adminId = (int)(Session::user()['id'] ?? 0);
        if ($id > 0) {
            $this->rewards->update($id, $name, $category, $description, $cost, $stock, $minTierId > 0 ? $minTierId : null, $isActive);
            $this->audit->record($adminId, 'admin', 'reward.update', 'rewards', $id, ['name' => $name], $request->ipHash());
            Session::flash('success', 'Reward updated.');
        } else {
            $newId = $this->rewards->create($name, $category, $description, $cost, $stock, $minTierId > 0 ? $minTierId : null, $isActive, $adminId);
            $this->audit->record($adminId, 'admin', 'reward.create', 'rewards', $newId, ['name' => $name], $request->ipHash());
            Session::flash('success', 'Reward created.');
        }

        Response::redirect('index.php?page=admin/rewards');
    }

    public function redemptions(Request $request): void
    {
        View::render('admin/redemptions.php', 'admin_layout.php', [
            'pageTitle' => 'Reward Redemption Management',
            'pageSubtitle' => 'Review pending requests, fulfill approved rewards, or issue refunds',
            'activeNav' => 'rewards',
            'redemptions' => $this->redemptions->allWithDetails(),
        ]);
    }

    public function transitionRedemption(Request $request): void
    {
        $redemptionId = (int)$request->post('redemption_id', '0');
        $targetStatus = $request->post('target_status');
        $notes = $request->post('admin_notes');
        $adminId = (int)(Session::user()['id'] ?? 0);

        $res = $this->rewardService->transitionStatus($redemptionId, $targetStatus, $adminId, $notes, $request->ipHash());
        if (!$res['ok']) {
            Session::flash('error', $res['error'] ?? 'Unable to update redemption.');
        } else {
            Session::flash('success', 'Redemption status updated to ' . ucfirst($targetStatus) . '.');
        }
        Response::redirect('index.php?page=admin/redemptions');
    }
}
