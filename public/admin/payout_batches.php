<?php
/**
 * Payout batches: send many approved payouts at once through a mobile-money
 * bulk payment portal or a bank batch, instead of one by one.
 *
 *   1. Create a batch for a method (all approved payouts you may send).
 *   2. Download its CSV and upload it to the bulk payment portal or bank.
 *   3. Confirm: upload the portal's results file, or mark the whole batch sent
 *      with its reference.
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_login('admin');
$batchId = query_int('id');

if ($batchId && query('download') === '1') {
    $batch = find_payout_batch($batchId);
    if (!$batch) {
        http_response_code(404);
        exit('Batch not found.');
    }
    if (!mfa_fresh()) {
        flash('error', 'Enter your authenticator code (confirm any action on this page) before downloading payment details.');
        redirect('/admin/payout_batches.php', ['id' => $batchId]);
    }
    log_admin_action($me, 'payout.batch_download', 'payout_batch', $batchId);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="agriplex-payouts-batch-' . $batchId . '.csv"');
    header('Cache-Control: no-store');
    echo payout_batch_csv($batchId);
    exit;
}

if (is_post()) {
    csrf_check();
    $code = input('code');
    switch (input('action')) {
        case 'create':
            [$err, $newId] = create_payout_batch(input('method'), $me, $code);
            flash($err ? 'error' : 'success', $err ?: 'Batch #' . $newId . ' created. Download the file and send it through the bulk payment portal or bank.');
            redirect('/admin/payout_batches.php', $newId ? ['id' => $newId] : []);
        case 'results':
            $file = $_FILES['results'] ?? null;
            $csv = $file && ($file['error'] ?? 1) === UPLOAD_ERR_OK && $file['size'] < 2 * 1048576 && is_uploaded_file($file['tmp_name'])
                ? (string) file_get_contents($file['tmp_name']) : '';
            if ($csv === '') {
                flash('error', 'Choose the results file (CSV) from the bulk payment portal.');
            } else {
                [$err, $sent, $failed, $skipped] = apply_payout_results($batchId, $me, $csv, $code);
                flash($err ? 'error' : 'success', $err ?: "Results applied: $sent sent, $failed failed, $skipped lines skipped.");
            }
            redirect('/admin/payout_batches.php', ['id' => $batchId]);
        case 'complete':
            [$err, $sent] = complete_payout_batch($batchId, $me, input('reference'), $code);
            flash($err ? 'error' : 'success', $err ?: "$sent payout(s) marked as sent.");
            redirect('/admin/payout_batches.php', ['id' => $batchId]);
    }
    redirect('/admin/payout_batches.php');
}

$needCode = !mfa_fresh();
$ready = batchable_payouts($me);
$batch = $batchId ? find_payout_batch($batchId) : null;
$batches = db()->query('SELECT b.*, u.name AS created_by_name FROM payout_batches b JOIN users u ON u.id = b.created_by ORDER BY b.id DESC LIMIT 50')->fetchAll();

$pageTitle = 'Admin · Payout batches';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
$codeField = fn () => $needCode ? '<input type="text" name="code" placeholder="Authenticator code" inputmode="numeric" maxlength="7" autocomplete="one-time-code" required>' : '';
?>
<p class="muted small">Send many payouts at once: create a batch, upload its file to the EcoCash/OneMoney bulk payment portal or your bank, then confirm the results here. <?= payouts_need_two_admins() ? 'Only payouts approved by another admin go into your batches.' : '' ?> <a href="<?= e(url('/admin/payouts.php')) ?>">Approve or send single payouts</a>.</p>

<?php if ($batch): ?>
    <?php $rows = payout_batch_rows((int) $batch['id']); $pending = array_filter($rows, fn ($r) => $r['status'] === 'pending'); ?>
    <section class="card">
        <h2>Batch #<?= e($batch['id']) ?> · <?= e(PAYOUT_METHODS[$batch['method']] ?? $batch['method']) ?> · <?= status_badge($batch['status'] === 'completed' ? 'payout_paid' : 'payout_pending') ?></h2>
        <p class="small muted">Created <?= e(fmt_datetime($batch['created_at'])) ?> by <?= e($batch['created_by_name']) ?> · <?= (int) $batch['payout_count'] ?> payouts · <?= e(money($batch['total_amount'])) ?></p>
        <?php if ($pending): ?>
            <p><a class="btn btn-outline" href="<?= e(url('/admin/payout_batches.php', ['id' => $batch['id'], 'download' => 1])) ?>">Download file (<?= count($pending) ?> to send)</a></p>
            <div class="grid-2">
                <form method="post" enctype="multipart/form-data" class="card">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="results">
                    <h3>Upload results</h3>
                    <p class="small muted">CSV with columns Reference (AGP…), Status (paid or failed), Transaction ID, and optionally a Note.</p>
                    <input type="file" name="results" accept=".csv,text/csv" required>
                    <?= $codeField() ?>
                    <button class="btn btn-small" type="submit">Apply results</button>
                </form>
                <form method="post" class="card">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="complete">
                    <h3>All sent</h3>
                    <p class="small muted">If the whole batch went through, enter the bulk payment or bank batch reference.</p>
                    <input type="text" name="reference" placeholder="Batch reference" maxlength="60" required>
                    <?= $codeField() ?>
                    <button class="btn btn-small" type="submit" data-confirm="Mark all <?= count($pending) ?> remaining payouts in this batch as sent?">Mark all sent</button>
                </form>
            </div>
        <?php endif; ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Reference</th><th>Recipient</th><th>Send to</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= e(payout_ref((int) $r['id'])) ?></td>
                        <td><?= e($r['recipient_name']) ?></td>
                        <td class="small"><?= e($r['destination']) ?></td>
                        <td><?= e(money($r['amount'])) ?></td>
                        <td><?= status_badge('payout_' . $r['status']) ?><?php if ($r['reference']): ?><br><span class="muted small">ref <?= e($r['reference']) ?></span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <h2>Ready to batch</h2>
    <?php if ($ready): ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Method</th><th>Payouts</th><th>Total</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($ready as $method => [$n, $total]): ?>
                    <tr>
                        <td><?= e(PAYOUT_METHODS[$method] ?? $method) ?></td>
                        <td><?= (int) $n ?></td>
                        <td><?= e(money($total)) ?></td>
                        <td>
                            <form method="post" class="payout-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="create">
                                <input type="hidden" name="method" value="<?= e($method) ?>">
                                <?= $codeField() ?>
                                <button class="btn btn-small" type="submit">Create batch</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="muted">No approved payouts are waiting<?= payouts_need_two_admins() ? ' that you can send (you cannot batch payouts you approved yourself)' : '' ?>.</p>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Recent batches</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Batch</th><th>Method</th><th>Payouts</th><th>Total</th><th>Created</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($batches as $b): ?>
                <tr>
                    <td><a href="<?= e(url('/admin/payout_batches.php', ['id' => $b['id']])) ?>">#<?= e($b['id']) ?></a></td>
                    <td><?= e(PAYOUT_METHODS[$b['method']] ?? $b['method']) ?></td>
                    <td><?= (int) $b['payout_count'] ?></td>
                    <td><?= e(money($b['total_amount'])) ?></td>
                    <td class="small"><?= e(fmt_datetime($b['created_at'])) ?> · <?= e($b['created_by_name']) ?></td>
                    <td><?= e($b['status'] === 'completed' ? 'Completed' : 'Waiting for results') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$batches): ?><tr><td colspan="6" class="muted center">No batches yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
