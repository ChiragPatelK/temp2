<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLogModel;
use App\Models\BatchModel;
use App\Models\ProductCodeModel;
use PDO;

/**
 * Handles batch product-code generation, audited CSV export, QR label reprinting, and code blocking.
 */
final class BatchCodeService
{
    private PDO $pdo;
    private BatchModel $batches;
    private ProductCodeModel $codes;
    private CryptoCodeService $crypto;
    private AuditLogModel $audit;

    public function __construct(
        PDO $pdo,
        BatchModel $batches,
        ProductCodeModel $codes,
        CryptoCodeService $crypto,
        AuditLogModel $audit
    ) {
        $this->pdo = $pdo;
        $this->batches = $batches;
        $this->codes = $codes;
        $this->crypto = $crypto;
        $this->audit = $audit;
    }

    /**
     * @return array{ok: bool, error?: string, count?: int, first_serial?: string, last_serial?: string}
     */
    public function generateForBatch(int $batchId, int $quantity, int $adminUserId, string $ipHash): array
    {
        if ($quantity < 1 || $quantity > 1000) {
            return ['ok' => false, 'error' => 'Quantity must be between 1 and 1,000 codes per generation batch.'];
        }

        $this->pdo->beginTransaction();
        try {
            $batch = $this->batches->findByIdForUpdate($batchId);
            if ($batch === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Selected production batch was not found.'];
            }
            if ($batch['status'] !== 'active' || (int)$batch['product_active'] !== 1) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Codes can only be generated for an active batch of an active product.'];
            }

            $productId = (int)$batch['product_id'];
            $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$batch['product_sku']));
            $prefix = substr($prefix, 0, 8) . '-B' . $batchId;

            $seqStart = $this->codes->maxSequenceForBatch($batchId);
            $firstSerial = '';
            $lastSerial = '';

            for ($i = 1; $i <= $quantity; $i++) {
                $seq = $seqStart + $i;
                $serial = sprintf('%s-%06d', $prefix, $seq);
                $plaintext = $this->crypto->generatePlaintextCode();
                $hmac = $this->crypto->computeHmac($plaintext);
                $enc = $this->crypto->encryptCode($plaintext, $batchId, $productId, $serial);

                $this->codes->insertCode(
                    $batchId,
                    $productId,
                    $serial,
                    $hmac,
                    $enc['ciphertext'],
                    $enc['iv'],
                    $enc['tag'],
                    $enc['key_version'],
                    $adminUserId
                );

                if ($i === 1) {
                    $firstSerial = $serial;
                }
                $lastSerial = $serial;
            }

            $this->audit->record(
                $adminUserId,
                'admin',
                'code.generate',
                'product_batches',
                $batchId,
                ['quantity' => $quantity, 'first_serial' => $firstSerial, 'last_serial' => $lastSerial],
                $ipHash
            );

            $this->pdo->commit();
            return [
                'ok' => true,
                'count' => $quantity,
                'first_serial' => $firstSerial,
                'last_serial' => $lastSerial,
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[TrueReward CodeGen] Failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Unable to generate batch codes right now.'];
        }
    }

    /**
     * Decrypts eligible batch codes in memory for authorized Admin export or QR sheet printing.
     *
     * @return array{ok: bool, error?: string, rows?: array}
     */
    public function prepareExportOrReprint(
        int $batchId,
        bool $skipRedeemedAndBlocked,
        int $limit,
        int $adminUserId,
        string $reason,
        string $actionType,
        string $ipHash
    ): array {
        $trimmedReason = trim($reason);
        if (mb_strlen($trimmedReason) < 3) {
            return ['ok' => false, 'error' => 'Please provide a brief audit reason for exporting or reprinting codes.'];
        }

        $this->pdo->beginTransaction();
        try {
            $rows = $this->codes->findForExport($batchId, $skipRedeemedAndBlocked, $limit);
            if (empty($rows)) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'No matching codes found in this batch for export/reprint.'];
            }

            $decrypted = [];
            $codeIds = [];
            foreach ($rows as $row) {
                $rowStatus = (string)$row['status'];
                if ($skipRedeemedAndBlocked && !in_array($rowStatus, ['generated', 'printed'], true)) {
                    continue;
                }

                $codeIds[] = (int)$row['id'];
                $formattedCode = $this->crypto->decryptCode(
                    (string)$row['code_ciphertext'],
                    (string)$row['code_iv'],
                    (string)$row['code_tag'],
                    (int)$row['batch_id'],
                    (int)$row['product_id'],
                    (string)$row['serial_number']
                );
                $decrypted[] = [
                    'id' => (int)$row['id'],
                    'serial_number' => (string)$row['serial_number'],
                    'batch_code' => (string)$row['batch_code'],
                    'sku' => (string)$row['sku'],
                    'product_name' => (string)$row['product_name'],
                    'status' => $rowStatus === 'generated' ? 'printed' : $rowStatus,
                    'print_count' => (int)$row['print_count'] + 1,
                    'verification_code' => $formattedCode,
                ];
            }

            if (empty($codeIds)) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'No matching codes found in this batch for export/reprint.'];
            }

            $this->codes->markPrinted($codeIds, $adminUserId);

            $auditAction = $actionType === 'export' ? 'code.export' : 'code.reprint';
            $this->audit->record(
                $adminUserId,
                'admin',
                $auditAction,
                'product_batches',
                $batchId,
                [
                    'count' => count($decrypted),
                    'first_serial' => $decrypted[0]['serial_number'],
                    'last_serial' => $decrypted[count($decrypted) - 1]['serial_number'],
                    'reason' => mb_substr($trimmedReason, 0, 160),
                ],
                $ipHash
            );

            $this->pdo->commit();
            return ['ok' => true, 'rows' => $decrypted];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[TrueReward Export] Failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Unable to decrypt batch codes for export/reprint.'];
        }
    }

    public function setBlockStatus(int $codeId, bool $block, int $adminUserId, string $ipHash): array
    {
        $this->pdo->beginTransaction();
        try {
            $code = $this->codes->findByIdForUpdate($codeId);
            if ($code === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Product code not found.'];
            }

            $currentStatus = (string)$code['status'];
            if ($currentStatus === 'redeemed') {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Already redeemed codes cannot be blocked or unblocked.'];
            }
            if ($currentStatus === 'recalled') {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Recalled codes cannot be unblocked or changed back to generated/printed.'];
            }

            $target = $block ? 'blocked' : ((int)$code['print_count'] > 0 ? 'printed' : 'generated');
            if ($currentStatus === $target) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => "Product code is already {$target}."];
            }

            $allowedFrom = $block ? ['generated', 'printed'] : ['blocked'];
            if (!$this->codes->updateStatusIfIn($codeId, $target, $allowedFrom)) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Product code status changed concurrently and could not be updated.'];
            }

            $this->audit->record(
                $adminUserId,
                'admin',
                $block ? 'code.block' : 'code.unblock',
                'product_codes',
                $codeId,
                ['serial_number' => $code['serial_number'], 'from_status' => $currentStatus, 'new_status' => $target],
                $ipHash
            );
            $this->pdo->commit();
            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'Unable to update code status.'];
        }
    }
}
