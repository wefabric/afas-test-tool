<?php

declare(strict_types=1);

use AfasTest\ActionResult;
use AfasTest\HttpResponse;
use AfasTest\View;

/**
 * @var ActionResult $result
 * @var string $csrfToken
 */

$data = $result->data;
/** @var HttpResponse $response */
$response = $data['response'];
$rows = $data['rows'];
$columns = array_column($data['fields'], 'name');
$pages = [
    'Vorige pagina' => $data['hasPreviousPage'] ? max(0, $data['skip'] - $data['take']) : null,
    'Volgende pagina' => $data['hasNextPage'] ? $data['skip'] + $data['take'] : null,
];
?>
<div class="alert alert-success">
    <strong><?= count($rows) ?> record(s) opgehaald</strong>
    <p>
        skip <?= View::e($data['skip']) ?>, take <?= View::e($data['take']) ?>,
        sortering <?= $data['orderBy'] === null ? '<em>geen</em>' : '<code>' . View::e($data['orderBy']) . '</code>' ?>.
        HTTP <?= View::e($response->status) ?> in <?= View::e($response->durationMs) ?> ms.
    </p>
</div>

<div class="row">
    <?php foreach ($pages as $label => $skip): ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= View::e($csrfToken) ?>">
            <input type="hidden" name="action" value="connector">
            <input type="hidden" name="take" value="<?= View::e($data['take']) ?>">
            <input type="hidden" name="skip" value="<?= View::e($skip ?? 0) ?>">
            <input type="hidden" name="orderBy" value="<?= View::e($data['orderBy'] ?? '') ?>">
            <button type="submit" class="secondary" <?= $skip === null ? 'disabled' : '' ?>><?= View::e($label) ?></button>
        </form>
    <?php endforeach ?>
</div>

<?php if ($rows === []): ?>
    <p class="muted">Geen records in dit antwoord. Controleer het vaste filter in de GetConnector of verlaag skip.</p>
<?php else: ?>
    <h3>Records</h3>
    <p class="muted">Lange waarden zijn ingekort; beweeg over een cel voor meer tekst.</p>
    <div class="scroll">
        <table>
            <tr>
                <th>#</th>
                <?php foreach ($columns as $column): ?>
                    <th><?= View::e($column) ?></th>
                <?php endforeach ?>
            </tr>
            <?php foreach ($rows as $index => $row): ?>
                <tr>
                    <td><?= $data['skip'] + $index + 1 ?></td>
                    <?php foreach ($columns as $column): ?>
                        <td><?= array_key_exists($column, $row) ? View::cell($row[$column]) : '<span class="muted">ontbreekt</span>' ?></td>
                    <?php endforeach ?>
                </tr>
            <?php endforeach ?>
        </table>
    </div>

    <h3>Velden in dit antwoord (<?= count($data['fields']) ?>)</h3>
    <p class="muted">Afgeleid uit de opgehaalde records. De officiële veldtypen staan bij Metadata bekijken.</p>
    <div class="scroll">
        <table>
            <tr><th>Veld</th><th>JSON-type(n)</th><th>Gevuld</th><th>Voorbeeldwaarde</th></tr>
            <?php foreach ($data['fields'] as $field): ?>
                <tr>
                    <td><code><?= View::e($field['name']) ?></code></td>
                    <td><?= View::e(implode(', ', $field['types'])) ?></td>
                    <td><?= View::e($field['filled']) ?> van <?= count($rows) ?></td>
                    <td><?= View::cell($field['example'], 80) ?></td>
                </tr>
            <?php endforeach ?>
        </table>
    </div>
<?php endif ?>

<details>
    <summary>Volledige JSON-response</summary>
    <pre><?= View::e(View::body($response->body)) ?></pre>
</details>
