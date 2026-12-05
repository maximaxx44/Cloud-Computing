<?php
// One capsule. Variables: $capsule, $isOwner
$id = (int) $capsule['id'];
$hasFile = $capsule['file_path'] !== null;
?>
<div class="narrow">
<?php if ($isOwner): ?>
  <a class="back-link" href="/">
    <?= icon('arrow-left') ?>
    Back to my capsules
  </a>
<?php else: ?>
  <a class="back-link" href="/wall">
    <?= icon('arrow-left') ?>
    Back to the wall
  </a>
<?php endif; ?>

<?php if (!capsule_is_opened($capsule)): ?>
  <div class="card sealed-view">
    <div class="seal">
      <?= icon('lock') ?>
    </div>
    <h1><?= e($capsule['title']) ?></h1>
    <p class="subtitle">This capsule is sealed until <?= time_tag($capsule['open_at']) ?>.</p>
    <p class="countdown"><?= e(countdown($capsule['open_at'])) ?></p>
<?php if ($isOwner): ?>
    <div class="actions center">
      <?= render_template('partials/delete-form', ['id' => $id]) ?>
    </div>
<?php endif; ?>
  </div>
<?php else: ?>
  <article class="card">
    <span class="badge badge-opened">
      <?= icon('lock-open') ?>
      Opened
    </span>
    <h1 style="margin-top:8px"><?= e($capsule['title']) ?></h1>
    <p class="subtitle">Sealed on <?= time_tag($capsule['created_at']) ?> · opened on <?= time_tag($capsule['opened_at']) ?></p>
<?php if ($translationError !== null): ?>
    <p role="alert"><?= e($translationError) ?></p>
<?php endif; ?>
    <div class="letter"><?= e($capsule['message']) ?></div>
<?php if ($canTranslate): ?>
    <form class="actions" method="post" action="/capsules/<?= $id ?>/translate">
      <?= csrf_field() ?>
      <label>Original language
        <select name="source">
<?php foreach (capsule_translation_languages() as $code => $label): ?>
          <option value="<?= e($code) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
      </label>
      <label>Translate to
        <select name="target">
<?php foreach (array_reverse(capsule_translation_languages(), true) as $code => $label): ?>
          <option value="<?= e($code) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
        </select>
      </label>
      <button class="btn btn-secondary" type="submit">Translate message</button>
    </form>
    <p class="subtitle">Translation sends the public message to Amazon Translate.</p>
<?php if ($translation !== null): ?>
    <h2>Machine translation</h2>
    <div class="letter"><?= e($translation) ?></div>
<?php endif; ?>
<?php endif; ?>
<?php if ($hasFile && capsule_is_image($capsule)): ?>

    <img class="attachment-image" src="/capsules/<?= $id ?>/file" alt="Attachment: <?= e($capsule['file_name']) ?>">
<?php endif; ?>
<?php if ($hasFile || $isOwner): ?>

    <div class="actions">
<?php if ($hasFile): ?>
      <a class="btn btn-secondary" href="/capsules/<?= $id ?>/file?download=1">
        <?= icon('download') ?>
        Download <?= e($capsule['file_name']) ?>
      </a>
<?php endif; ?>
<?php if ($isOwner): ?>
      <?= render_template('partials/delete-form', ['id' => $id]) ?>
<?php endif; ?>
    </div>
<?php endif; ?>
  </article>
<?php endif; ?>
</div>
