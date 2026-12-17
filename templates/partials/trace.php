<?php

declare(strict_types=1);

use AfasTest\ActionResult;
use AfasTest\View;

/** @var ActionResult $result */
?>
<h3>Uitgevoerde HTTP-verzoeken</h3>
<?php if ($result->trace === []): ?>
    <p class="muted">Er is geen verzoek naar AFAS verstuurd.</p>
<?php else: ?>
    <div class="scroll">
        <table>
            <tr><th>#</th><th>Methode</th><th>URL</th><th>Status</th><th>Duur</th><th>Opmerking</th></tr>
            <?php foreach ($result->trace as $index => $request): ?>
                <tr>
                    <td><?= $index + 1 ?></td>
                    <td><?= View::e($request['method']) ?></td>
                    <td><code><?= View::e($request['url']) ?></code></td>
                    <td class="<?= $request['status'] !== null && $request['status'] < 300 ? 'ok' : 'fail' ?>">
                        <?= View::e($request['status'] ?? 'geen antwoord') ?>
                    </td>
                    <td><?= View::e($request['durationMs']) ?> ms</td>
                    <td><?= View::e($request['note'] ?? '') ?></td>
                </tr>
            <?php endforeach ?>
        </table>
    </div>
    <?php if ($config?->useDpop): ?>
        <p class="muted">Een herhaald verzoek met dezelfde URL na een 400 of 401 is de DPoP-nonce-uitwisseling die AFAS voorschrijft.</p>
    <?php endif ?>
<?php endif ?>
