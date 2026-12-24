<?php
// The DOM contains only a fixed placeholder. Browsers submit an empty value until an owner types.
return static function (string $key, bool $saved, int $limit = 0): void { ?>
    <input type="password" name="<?= e($key) ?>" autocomplete="new-password" spellcheck="false"
           placeholder="<?= $saved ? '••••••••' : 'Not configured' ?>"
           aria-describedby="state-<?= e($key) ?>"<?= $limit ? ' maxlength="'.$limit.'"' : '' ?>>
    <small id="state-<?= e($key) ?>" class="<?= $saved ? 'credential-state is-saved' : 'sr-only' ?>"><?= $saved ? 'Saved · Leave blank to keep' : 'Not configured' ?></small>
<?php };
