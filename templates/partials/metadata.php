<?php

declare(strict_types=1);

use AfasTest\ActionResult;
use AfasTest\HttpResponse;
use AfasTest\View;

/** @var ActionResult $result */

$data = $result->data;
/** @var HttpResponse $response */
$response = $data['response'];
?>
<div class="alert alert-success">
    <strong><?= count($data['fields']) ?> veld(en) gevonden</strong>
    <p>HTTP <?= View::e($response->status) ?> in <?= View::e($response->durationMs) ?> ms.</p>
</div>

<?php if ($data['general'] !== []): ?>
    <h3>Algemeen</h3>
    <table class="kv">
        <?php foreach ($data['general'] as $name => $value): ?>
            <tr><th><?= View::e($name) ?></th><td><?= View::cell($value, 300) ?></td></tr>
        <?php endforeach ?>
    </table>
<?php endif ?>

<?php if ($data['fields'] !== []): ?>
    <h3>Velden</h3>
    <p class="muted">
        <code>id</code> is de naam in de JSON-response en de waarde voor sorteren en filteren.
        <code>fieldId</code> is de veldidentificatie in Profit.
    </p>
    <div class="scroll">
        <table>
            <tr>
                <?php foreach ($data['columns'] as $column): ?>
                    <th><?= View::e($column) ?></th>
                <?php endforeach ?>
            </tr>
            <?php foreach ($data['fields'] as $field): ?>
                <tr>
                    <?php foreach ($data['columns'] as $column): ?>
                        <td><?= array_key_exists($column, $field) ? View::cell($field[$column], 200) : '' ?></td>
                    <?php endforeach ?>
                </tr>
            <?php endforeach ?>
        </table>
    </div>
<?php endif ?>

<details>
    <summary>Volledige JSON-response</summary>
    <pre><?= View::e(View::body($response->body)) ?></pre>
</details>
