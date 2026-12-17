<?php

declare(strict_types=1);

use AfasTest\AfasException;
use AfasTest\View;

/**
 * @var AfasException $error
 * @var ?string $extraHint
 */
?>
<div class="alert alert-error">
    <strong><?= View::e($error->title) ?></strong>
    <p><?= View::e($error->getMessage()) ?></p>
    <?php if ($error->hints !== [] || $extraHint !== null): ?>
        <p><strong>Wat nu?</strong></p>
        <ul>
            <?php foreach ($error->hints as $hint): ?>
                <li><?= View::e($hint) ?></li>
            <?php endforeach ?>
            <?php if ($extraHint !== null): ?>
                <li><?= View::e($extraHint) ?></li>
            <?php endif ?>
        </ul>
    <?php endif ?>
</div>

<?php if ($error->details !== []): ?>
    <h3>Technische details</h3>
    <table class="kv">
        <?php foreach ($error->details as $label => $value): ?>
            <tr><th><?= View::e($label) ?></th><td><code><?= View::e($value) ?></code></td></tr>
        <?php endforeach ?>
    </table>
<?php endif ?>

<?php if ($error->response !== null): ?>
    <details>
        <summary>Response-headers</summary>
        <table class="kv">
            <?php foreach (View::headers($error->response) as $name => $value): ?>
                <tr><th><?= View::e($name) ?></th><td><code><?= View::e($value) ?></code></td></tr>
            <?php endforeach ?>
        </table>
    </details>
    <details open>
        <summary>Response-body (gevoelige waarden verborgen)</summary>
        <?php if ($error->response->body === ''): ?>
            <p class="muted">Leeg antwoord.</p>
        <?php else: ?>
            <pre><?= View::e(View::body($error->response->body)) ?></pre>
        <?php endif ?>
    </details>
<?php endif ?>
