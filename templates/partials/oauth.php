<?php

declare(strict_types=1);

use AfasTest\ActionResult;
use AfasTest\Config;
use AfasTest\HttpResponse;
use AfasTest\View;

/**
 * @var ActionResult $result
 * @var Config $config
 */

$token = $result->data['token'];
/** @var HttpResponse $tokenResponse */
$tokenResponse = $result->data['tokenResponse'];
$clockSkew = $result->data['clockSkewSeconds'];
$apiCheck = $result->data['apiCheck'];
?>
<div class="alert alert-success">
    <strong>Authenticatie geslaagd</strong>
    <p>AFAS gaf een access token uit (HTTP <?= View::e($tokenResponse->status) ?>, <?= View::e($tokenResponse->durationMs) ?> ms).</p>
</div>

<h3>Access token</h3>
<table class="kv">
    <tr><th>token_type</th><td><code><?= View::e($token['type']) ?></code></td></tr>
    <tr><th>Token (gemaskeerd)</th><td><code><?= View::e($token['masked']) ?></code></td></tr>
    <tr><th>expires_in</th><td><?= View::e($token['expiresIn']) ?> seconden (<?= View::e(round($token['expiresIn'] / 60)) ?> minuten)</td></tr>
    <tr><th>Geldig tot ongeveer</th><td><?= View::e($token['expiresAt']) ?></td></tr>
    <tr><th>Hergebruik</th><td class="muted">Binnen één test wordt het token hergebruikt tot 30 seconden voor het verloopt. Het token wordt nergens opgeslagen.</td></tr>
    <tr><th>DPoP</th><td>
        <?php if (! $token['dpopRequested']): ?>
            uit: het token is een Bearer-token.
        <?php elseif ($token['dpopBound']): ?>
            <span class="ok">token is DPoP-gebonden</span>, sleutel-thumbprint <code><?= View::e($token['dpopThumbprint']) ?></code>
            <?php if ($token['thumbprintMatches'] === true): ?>
                <br><span class="ok">cnf.jkt in het token komt overeen met de eigen sleutel.</span>
            <?php elseif ($token['thumbprintMatches'] === false): ?>
                <br><span class="fail">cnf.jkt in het token wijkt af van de eigen sleutel.</span>
            <?php endif ?>
        <?php else: ?>
            <span class="fail">aangevraagd, maar AFAS gaf token_type <?= View::e($token['type']) ?> terug.</span> Het token is niet aan de sleutel gebonden; de API-aanroepen gebruiken Bearer.
        <?php endif ?>
    </td></tr>
    <?php if ($clockSkew !== null): ?>
        <tr><th>Klokverschil met AFAS</th><td>
            <?= View::e(sprintf('%+d', $clockSkew)) ?> seconden
            <?php if (abs($clockSkew) > 30): ?>
                <span class="fail">: de systeemklok wijkt flink af. Dat kan DPoP en tokenvalidatie verstoren.</span>
            <?php endif ?>
        </td></tr>
    <?php endif ?>
</table>

<?php if ($token['isJwt']): ?>
    <h3>Claims in het token</h3>
    <p class="muted">Alleen gedecodeerd om te tonen, niet gevalideerd. Overige claims worden alleen bij naam genoemd.</p>
    <table class="kv">
        <?php foreach ($token['claims'] as $name => $value): ?>
            <tr><th><?= View::e($name) ?></th><td><code><?= View::e($value) ?></code></td></tr>
        <?php endforeach ?>
        <?php if ($token['otherClaimNames'] !== []): ?>
            <tr><th>Overige claims</th><td><?= View::e(implode(', ', $token['otherClaimNames'])) ?></td></tr>
        <?php endif ?>
    </table>
<?php else: ?>
    <p class="muted">Het token is geen JWT (opaque token); er zijn geen claims te tonen.</p>
<?php endif ?>

<details>
    <summary>Tokenresponse (token gemaskeerd)</summary>
    <pre><?= View::e($result->data['tokenResponseBody']) ?></pre>
    <table class="kv">
        <?php foreach (View::headers($tokenResponse) as $name => $value): ?>
            <tr><th><?= View::e($name) ?></th><td><code><?= View::e($value) ?></code></td></tr>
        <?php endforeach ?>
    </table>
</details>

<h3>API-controle met het token (GET /metainfo)</h3>
<?php if (! $apiCheck['succeeded']): ?>
    <?php $error = $apiCheck['error']; $extraHint = null; ?>
    <p>Het token is uitgegeven, maar de API weigert het controleverzoek naar <code>/metainfo</code>:</p>
    <?php require __DIR__ . '/error.php' ?>
    <p class="muted">Deze controle gebruikt het algemene metainfo-endpoint. Test ook "GetConnector testen": dat kan alsnog slagen.</p>
<?php else: ?>
    <div class="alert alert-success">De API accepteert het token.</div>

    <?php if ($apiCheck['match'] === null): ?>
        <div class="alert alert-error">
            GetConnector <code><?= View::e($config->getConnector) ?></code> staat <strong>niet</strong> in de lijst van GetConnectoren die aan deze app connector gekoppeld zijn.
            Vraag de AFAS-beheerder om hem toe te voegen, of controleer de naam.
        </div>
    <?php elseif ($apiCheck['match']['id'] !== $config->getConnector): ?>
        <div class="alert alert-warning">
            De GetConnector staat in de lijst als <code><?= View::e($apiCheck['match']['id']) ?></code>. Gebruik exact die schrijfwijze in AFAS_GETCONNECTOR.
        </div>
    <?php else: ?>
        <div class="alert alert-success">
            GetConnector <code><?= View::e($config->getConnector) ?></code> is gekoppeld aan de app connector. Volgende stap: <strong>GetConnector testen</strong>.
        </div>
    <?php endif ?>

    <?php if ($apiCheck['info'] !== []): ?>
        <table class="kv">
            <?php foreach ($apiCheck['info'] as $name => $value): ?>
                <tr><th><?= View::e($name) ?></th><td><?= View::e($value) ?></td></tr>
            <?php endforeach ?>
        </table>
    <?php endif ?>

    <details>
        <summary>Gekoppelde GetConnectoren (<?= count($apiCheck['getConnectors']) ?>)</summary>
        <table>
            <tr><th>id</th><th>description</th></tr>
            <?php foreach ($apiCheck['getConnectors'] as $connector): ?>
                <tr class="<?= strcasecmp($connector['id'], $config->getConnector) === 0 ? 'highlight' : '' ?>">
                    <td><code><?= View::e($connector['id']) ?></code></td>
                    <td><?= View::e($connector['description']) ?></td>
                </tr>
            <?php endforeach ?>
        </table>
    </details>
<?php endif ?>
