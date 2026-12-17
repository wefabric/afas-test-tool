<?php

declare(strict_types=1);

use AfasTest\ActionResult;
use AfasTest\AfasClient;
use AfasTest\Config;
use AfasTest\Secrets;
use AfasTest\View;

/**
 * @var ?Config $config
 * @var list<string> $configProblems
 * @var ?ActionResult $result
 * @var ?string $notice
 * @var array{take: int, skip: int, orderBy: string} $form
 * @var string $csrfToken
 */

$disabled = $config === null ? 'disabled' : '';
$actionTitles = [
    'oauth' => 'OAuth-verbinding',
    'connector' => 'GetConnector',
    'metadata' => 'Metadata',
];
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>AFAS GetConnector-test</title>
    <style>
        :root { --border: #d0d7de; --muted: #57606a; --bg: #f6f8fa; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 15px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; color: #1f2328; background: var(--bg); }
        header { background: #1f2328; color: #fff; padding: 16px 24px; }
        header h1 { margin: 0; font-size: 20px; }
        header p { margin: 4px 0 0; color: #d0d7de; }
        main { max-width: 1280px; margin: 0 auto; padding: 24px; }
        .card { background: #fff; border: 1px solid var(--border); border-radius: 8px; padding: 16px 20px; margin-bottom: 20px; }
        h2 { font-size: 18px; margin: 0 0 12px; }
        h3 { font-size: 15px; margin: 20px 0 8px; }
        .actions { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
        .action { border: 1px solid var(--border); border-radius: 6px; padding: 12px 16px; display: flex; flex-direction: column; gap: 8px; }
        .action h3 { margin: 0; }
        .action p { margin: 0; color: var(--muted); font-size: 14px; }
        label { display: flex; flex-direction: column; font-size: 13px; color: var(--muted); gap: 2px; }
        input { font: inherit; padding: 4px 8px; border: 1px solid var(--border); border-radius: 4px; }
        button { font: inherit; padding: 6px 14px; border-radius: 6px; border: 1px solid #1a7f37; background: #1f883d; color: #fff; cursor: pointer; align-self: flex-start; }
        button.secondary { background: #fff; color: #1f2328; border-color: var(--border); }
        button:disabled { opacity: .5; cursor: not-allowed; }
        .row { display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-end; }
        table { border-collapse: collapse; width: 100%; font-size: 13px; }
        th, td { border: 1px solid var(--border); padding: 4px 8px; text-align: left; vertical-align: top; }
        th { background: var(--bg); white-space: nowrap; }
        table.kv th { width: 220px; }
        .scroll { overflow-x: auto; }
        .alert { border-radius: 6px; padding: 10px 14px; margin: 12px 0; border: 1px solid; }
        .alert p, .alert ul { margin: 6px 0 0; }
        .alert-error { background: #ffebe9; border-color: #ff8182; }
        .alert-success { background: #dafbe1; border-color: #4ac26b; }
        .alert-warning { background: #fff8c5; border-color: #d4a72c; }
        .alert-info { background: #ddf4ff; border-color: #54aeff; }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13px; }
        pre { background: var(--bg); border: 1px solid var(--border); border-radius: 6px; padding: 10px; overflow: auto; max-height: 600px; font-size: 12px; }
        details { margin: 8px 0; }
        summary { cursor: pointer; font-weight: 600; }
        .muted { color: var(--muted); }
        .ok { color: #1a7f37; font-weight: 600; }
        .fail { color: #cf222e; font-weight: 600; }
        tr.highlight td { background: #dafbe1; }
    </style>
</head>
<body>
<header>
    <h1>AFAS GetConnector-test</h1>
    <?php if ($config?->environmentType->isProduction() ?? true): ?>
        <p>Technische testopstelling. Verbindt rechtstreeks met de <strong>productieomgeving</strong> en voert alleen leesverzoeken uit.</p>
    <?php else: ?>
        <p>Technische testopstelling. Verbindt met de <strong><?= View::e($config->environmentType->value) ?>omgeving</strong> en voert alleen leesverzoeken uit.</p>
    <?php endif ?>
</header>
<main>
    <section class="card">
        <h2>Configuratie</h2>
        <?php if ($config === null): ?>
            <div class="alert alert-error">
                <strong>De configuratie in .env is niet compleet</strong>
                <ul>
                    <?php foreach ($configProblems as $problem): ?>
                        <li><?= View::e($problem) ?></li>
                    <?php endforeach ?>
                </ul>
            </div>
        <?php else: ?>
            <table class="kv">
                <tr><th>Omgevingsnummer</th><td><?= View::e($config->environment) ?></td></tr>
                <tr><th>Omgevingstype</th><td><?= View::e($config->environmentType->value) ?></td></tr>
                <tr><th>API-basis-URL</th><td><code><?= View::e($config->baseUrl()) ?></code></td></tr>
                <tr><th>Tokenendpoint</th><td><code><?= View::e($config->tokenUrl()) ?></code></td></tr>
                <tr><th>Client ID</th><td><?= View::e(Secrets::mask($config->clientId)) ?></td></tr>
                <tr><th>Client secret</th><td>ingesteld <span class="muted">(wordt nooit getoond)</span></td></tr>
                <tr><th>Client authenticatie</th><td><code>client_secret_post</code> <span class="muted">(client_id en client_secret in de body)</span></td></tr>
                <tr><th>GetConnector</th><td><code><?= View::e($config->getConnector) ?></code></td></tr>
                <tr><th>DPoP</th><td><?= $config->useDpop ? 'aan (ES256, nieuwe sleutel per test)' : 'uit (Bearer-token)' ?></td></tr>
                <tr><th>PHP</th><td><?= View::e(PHP_VERSION) ?></td></tr>
            </table>
        <?php endif ?>
    </section>

    <section class="card">
        <h2>Tests</h2>
        <div class="actions">
            <form method="post" class="action">
                <input type="hidden" name="csrf" value="<?= View::e($csrfToken) ?>">
                <input type="hidden" name="action" value="oauth">
                <h3>1. OAuth-verbinding</h3>
                <p>Vraagt een access token aan met de client credentials flow en controleert met <code>GET /metainfo</code> of de API het token accepteert.</p>
                <button type="submit" <?= $disabled ?>>Test OAuth-verbinding</button>
            </form>

            <form method="post" class="action">
                <input type="hidden" name="csrf" value="<?= View::e($csrfToken) ?>">
                <input type="hidden" name="action" value="connector">
                <h3>2. GetConnector</h3>
                <p>Haalt records op uit <code><?= View::e($config?->getConnector ?? 'de GetConnector') ?></code>.</p>
                <div class="row">
                    <label>Aantal (take)
                        <input type="number" name="take" min="1" max="<?= AfasClient::MAX_TAKE ?>" value="<?= View::e($form['take']) ?>" size="5">
                    </label>
                    <label>Overslaan (skip)
                        <input type="number" name="skip" min="0" max="<?= AfasClient::MAX_SKIP ?>" value="<?= View::e($form['skip']) ?>" size="6">
                    </label>
                </div>
                <label>Sorteer op (orderbyfieldids, optioneel)
                    <input type="text" name="orderBy" value="<?= View::e($form['orderBy']) ?>" placeholder="bijvoorbeeld Id of -Datum,Id" pattern="<?= View::e(AfasClient::ORDER_BY_PATTERN) ?>">
                </label>
                <button type="submit" <?= $disabled ?>>GetConnector testen</button>
            </form>

            <form method="post" class="action">
                <input type="hidden" name="csrf" value="<?= View::e($csrfToken) ?>">
                <input type="hidden" name="action" value="metadata">
                <h3>3. Metadata</h3>
                <p>Haalt via <code>GET /metainfo/get/…</code> alle velden, veldtypen en veld-id's van de GetConnector op.</p>
                <button type="submit" <?= $disabled ?>>Metadata bekijken</button>
            </form>
        </div>
    </section>

    <?php if ($notice !== null): ?>
        <div class="alert alert-warning"><?= View::e($notice) ?></div>
    <?php endif ?>

    <?php if ($result !== null): ?>
        <section class="card">
            <h2>Resultaat: <?= View::e($actionTitles[$result->action] ?? $result->action) ?></h2>

            <?php if ($result->error !== null): ?>
                <?php $error = $result->error; $extraHint = $result->data['linkCheck'] ?? null; ?>
                <?php require __DIR__ . '/partials/error.php' ?>
            <?php endif ?>

            <?php foreach ($result->warnings as $warning): ?>
                <div class="alert alert-warning"><?= View::e($warning) ?></div>
            <?php endforeach ?>

            <?php if ($result->succeeded()): ?>
                <?php require __DIR__ . "/partials/{$result->action}.php" ?>
            <?php endif ?>

            <?php require __DIR__ . '/partials/trace.php' ?>
        </section>
    <?php endif ?>
</main>
</body>
</html>
