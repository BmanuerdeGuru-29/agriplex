<?php
/**
 * Crop doctor: free crop disease screening from a leaf photo.
 * The photo is queued for the AI worker, deleted once checked, and only the
 * result is kept. The page refreshes itself until the result is ready.
 */
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();
$crops = db()->query("SELECT name FROM crops WHERE name <> 'Other' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$error = null;
$result = null;
$checking = false;
$crop = query('crop');

if (is_post()) {
    csrf_check();
    $crop = input('crop');
    $file = $_FILES['photo'] ?? null;

    if (!config('ai.enabled')) {
        $error = 'The AI service is not available right now.';
    } elseif (rate_limited('ai', rate_subjects($me))) {
        $error = 'You have run a lot of checks in the last hour. Please try again a little later.';
    } elseif ($crop !== '' && !in_array($crop, $crops, true)) {
        $error = 'Choose a crop from the list, or leave it blank.';
    } elseif (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $error = 'Choose a photo of the affected leaf or plant.';
    } else {
        [$error, $photo] = store_image($file, (string) config('storage.doctor_dir'));
        if ($photo !== null) {
            $jobId = ai_queue('diagnose', 'diagnosis', 'doctor', $photo, $crop, (int) $me['id']);
            if ($jobId === null) {
                @unlink(config('storage.doctor_dir') . '/' . $photo);
                $error = 'You have run a lot of checks in the last hour. Please try again a little later.';
            } else {
                redirect('/crop_doctor.php', ['job' => $jobId]);
            }
        }
    }
}

// Showing one check: still waiting, failed, or done.
if (!is_post() && query_int('job') > 0) {
    $job = ai_job(query_int('job'));
    if ($job && (int) $job['user_id'] === (int) $me['id'] && $job['kind'] === 'diagnose') {
        $crop = (string) $job['crop'];
        if (in_array($job['status'], ['queued', 'running'], true)) {
            $checking = true;
            header('Refresh: 4'); // reload until the worker has finished
        } elseif ($job['status'] === 'failed') {
            $error = $job['error'] ?: 'The AI check failed.';
        } elseif ($job['assessment_id']) {
            $a = db()->prepare('SELECT * FROM ai_assessments WHERE id = ?');
            $a->execute([$job['assessment_id']]);
            if ($result = $a->fetch() ?: null) {
                $result['result'] = json_decode($result['result_json'], true) ?: [];
            }
        }
    }
}

$history = db()->prepare("SELECT * FROM ai_assessments WHERE user_id = ? AND kind = 'diagnosis' ORDER BY id DESC LIMIT 10");
$history->execute([$me['id']]);
$history = $history->fetchAll();

$pageTitle = t('doctor.title');
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>🌿 <?= e(t('doctor.title')) ?></h1>
        <p class="muted"><?= e(t('doctor.lead')) ?></p>
    </div>
</div>

<div class="layout-sidebar reverse">
    <section>
        <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($checking): ?>
            <div class="card checking" role="status">
                <h2>⏳ <?= e(t('doctor.checking')) ?></h2>
                <p><?= e(t('doctor.checking_lead')) ?></p>
                <p><a class="btn btn-outline" href="<?= e(url('/crop_doctor.php', ['job' => query_int('job')])) ?>"><?= e(t('doctor.refresh')) ?></a></p>
            </div>
        <?php endif; ?>

        <?php if ($result): $r = $result['result']; ?>
            <div class="card">
                <h2><?= ($r['healthy'] ?? null) === true ? '✅ ' . e(t('doctor.healthy')) : (($r['healthy'] ?? null) === false ? '⚠️ ' . e(t('doctor.problems')) : e(t('doctor.unclear'))) ?></h2>
                <p><?= e($result['summary']) ?></p>
                <?php if (!empty($r['note'])): ?><p class="muted small"><?= e($r['note']) ?></p><?php endif; ?>
                <?php if (!empty($r['conditions'])): ?>
                    <h3><?= e(t('doctor.could_be')) ?></h3>
                    <ul class="condition-list">
                        <?php foreach ($r['conditions'] as $c): ?>
                            <li><strong><?= e($c['name']) ?></strong> <span class="badge badge-<?= e(str_replace(' ', '_', $c['likelihood'])) ?>"><?= e(ucfirst($c['likelihood'])) ?></span><br><span class="muted small"><?= e($c['evidence']) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if (!empty($r['actions'])): ?>
                    <h3><?= e(t('doctor.todo')) ?></h3>
                    <ol>
                        <?php foreach ($r['actions'] as $a): ?><li><?= e($a) ?></li><?php endforeach; ?>
                    </ol>
                <?php endif; ?>
                <?php if (($r['healthy'] ?? null) === false): ?>
                    <?= supplier_box_html($me, 'crop_doctor', 'Where to get treatments and advice') ?>
                <?php endif; ?>
                <p class="muted small">
                    Checked by <?= $result['method'] === 'claude' ? 'AI vision' : 'an automatic colour check' ?> with <?= e($result['confidence']) ?> confidence.
                    If the problem spreads fast or affects many plants, contact your local Agritex extension officer.
                </p>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2><?= e(t('doctor.check')) ?></h2>
            <form method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <label><?= e(t('doctor.crop')) ?>
                    <select name="crop">
                        <option value=""><?= e(t('doctor.not_sure')) ?></option>
                        <?php foreach ($crops as $c): ?>
                            <option value="<?= e($c) ?>" <?= $crop === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?= e(t('doctor.photo')) ?>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                </label>
                <button class="btn" type="submit"><?= e(t('doctor.submit')) ?></button>
            </form>
            <p class="muted small"><?= e(t('doctor.tips')) ?></p>
        </div>
    </section>

    <aside class="card">
        <h2><?= e(t('doctor.history')) ?></h2>
        <?php if ($history): ?>
            <ul class="todo-list">
                <?php foreach ($history as $h): ?>
                    <li>
                        <?= $h['healthy'] === null ? '❔' : ((int) $h['healthy'] ? '✅' : '⚠️') ?>
                        <strong><?= e($h['crop'] ?: 'Unknown crop') ?></strong> · <span class="muted small"><?= e(fmt_datetime($h['created_at'])) ?></span><br>
                        <span class="small"><?= e(mb_strimwidth($h['summary'], 0, 120, '…')) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted"><?= e(t('doctor.none')) ?></p>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
