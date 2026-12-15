<?php

$status  = (int) ($status ?? 503);
$message = ! empty($message) ? (string) $message : 'Nous effectuons actuellement une opération de maintenance planifiée. Merci de revenir dans quelques instants.';
$refresh = isset($refresh) && is_numeric($refresh) && (int) $refresh > 0 ? (int) $refresh : null;
$retry   = isset($retry) && is_numeric($retry) && (int) $retry > 0 ? (int) $retry : null;

$safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if ($refresh !== null): ?>
        <meta http-equiv="refresh" content="<?= $refresh ?>">
    <?php endif; ?>
    <title>Maintenance en cours</title>
    <style>
        :root { color-scheme: light dark; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f8fafc;
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 1.5rem;
            box-sizing: border-box;
        }
        .card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 2.25rem 2.5rem;
            max-width: 520px;
            width: 100%;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
        }
        .header {
            display: flex;
            align-items: center;
            gap: .75rem;
            margin-bottom: 1rem;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            padding: .25rem .65rem;
            border-radius: 9999px;
            font-size: .75rem;
            font-weight: 700;
            letter-spacing: .04em;
            color: #b45309;
            background: #fef3c7;
        }
        h1 {
            margin: 0;
            font-size: 1.35rem;
            font-weight: 700;
            line-height: 1.3;
        }
        p {
            margin: 0;
            line-height: 1.6;
            color: #475569;
        }
        .meta {
            margin-top: 1.25rem;
            padding-top: 1rem;
            border-top: 1px solid #e2e8f0;
            font-size: .85rem;
            color: #64748b;
        }
        @media (prefers-color-scheme: dark) {
            body { background: #0f172a; color: #f1f5f9; }
            .card { background: #1e293b; border-color: #334155; box-shadow: none; }
            p { color: #cbd5e1; }
            .meta { border-color: #334155; color: #94a3b8; }
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="header">
            <span class="badge"><?= $status ?></span>
            <h1>Maintenance en cours</h1>
        </div>
        <p><?= $safeMessage ?></p>
        <?php if ($refresh !== null || $retry !== null): ?>
            <p class="meta">
                <?php if ($refresh !== null): ?>
                    Actualisation automatique dans <?= $refresh ?> seconde<?= $refresh > 1 ? 's' : '' ?>.
                <?php elseif ($retry !== null): ?>
                    Veuillez réessayer dans <?= $retry ?> seconde<?= $retry > 1 ? 's' : '' ?>.
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </main>
</body>
</html>
