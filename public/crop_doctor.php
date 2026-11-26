<?php
/**
 * Crop doctor: free crop disease screening from a leaf photo.
 * The photo is analysed and then discarded; only the result is kept.
 */
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();
$crops = db()->query("SELECT name FROM crops WHERE name <> 'Other' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$error = null;
$result = null;
$crop = query('crop');

if (is_post()) {
    csrf_check();
    $crop = input('crop');
    $file = $_FILES['photo'] ?? null;

    $recent = db()->prepare("SELECT COUNT(*) FROM ai_assessments WHERE user_id = ? AND kind = 'diagnosis' AND created_at > NOW() - INTERVAL 1 HOUR");
    $recent->execute([$me['id']]);

    if ((int) $recent->fetchColumn() >= (int) config('ai.diagnoses_per_hour', 20)) {
        $error = 'You have run a lot of checks in the last hour. Please try again a little later.';
    } elseif ($crop !== '' && !in_array($crop, $crops, true)) {
        $error = 'Choose a crop from the list, or leave it blank.';
    } elseif (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $error = 'Choose a photo of the affected leaf or plant.';
    } elseif ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > config('uploads.max_bytes')) {
        $error = 'The photo could not be uploaded. Use a JPEG, PNG or WebP under 5 MB.';
    } else {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(config('uploads.allowed_mime')[$mime])) {
            $error = 'The photo must be a JPEG, PNG or WebP image.';
        } else {
            [$r, $error] = ai_analyse('diagnose', $file['tmp_name'], $crop);
            if ($r !== null) {
                $result = ai_store('diagnosis', $r, $crop, (int) $me['id']);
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

        <?php if ($result): $r = $result['result']; ?>
            <div class="card">
                <h2><?= $r['healthy'] === true ? '✅ ' . e(t('doctor.healthy')) : ($r['healthy'] === false ? '⚠️ ' . e(t('doctor.problems')) : e(t('doctor.unclear'))) ?></h2>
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
                <?php if ($r['healthy'] === false): ?>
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
