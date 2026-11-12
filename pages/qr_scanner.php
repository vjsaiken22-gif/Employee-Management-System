<?php
require_once __DIR__ . '/../backend/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

if (strtoupper((string)$_SESSION['role']) !== 'HR') {
    http_response_code(403);
    exit('Access denied.');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Workplace QR Generator</title>

    <link rel="stylesheet" href="../css/style.css">

    <style>
        .qr-generator-card {
            background: #fff;
            padding: 24px;
            border-radius: 12px;
            max-width: 720px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .06);
        }

        .qr-generator-form {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 20px;
        }

        .qr-generator-form select {
            flex: 1;
            min-width: 220px;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
        }

        .qr-generator-form button {
            padding: 12px 18px;
            border: 0;
            border-radius: 7px;
            background: #1e40af;
            color: #fff;
            font-weight: bold;
            cursor: pointer;
        }

        .qr-generator-form button:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        .qr-display {
            margin-top: 24px;
            padding: 24px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
            text-align: center;
        }

        #workplaceQrCode {
            display: inline-block;
            min-width: 220px;
            min-height: 220px;
            padding: 12px;
            background: #fff;
            border-radius: 8px;
        }

        #workplaceQrCode img,
        #workplaceQrCode canvas {
            display: block;
            margin: auto;
        }

        .qr-countdown {
            margin-top: 16px;
            font-size: 18px;
        }

        .qr-note {
            color: #64748b;
            font-size: 14px;
            line-height: 1.5;
            margin-top: 16px;
        }

        #workplaceQrMessage {
            min-height: 1.5em;
            margin-top: 14px;
        }
    </style>
</head>

<body class="dashboard-page">

<header class="topbar">

    <div>
        <h2>Employee Management System</h2>
        <p>HR Workplace QR Generator</p>
    </div>

    <button id="logoutBtn" class="logout-btn" type="button">
        Log Out
    </button>

</header>

<main class="dashboard-container">

    <a href="../dashboard.php">← Back to Dashboard</a>

    <section class="welcome-section">
        <h1>Generate Workplace QR Code</h1>

        <p>
            Generate a temporary QR code for employees to scan
            when submitting their attendance.
        </p>
    </section>

    <section id="workplaceQrGeneratorPage" class="qr-generator-card">

        <h2>Select Workplace</h2>

        <p>
            Choose the workplace where employees will scan the QR code.
        </p>

        <div class="qr-generator-form">

            <select id="workplaceSelect">
                <option value="">Loading workplaces...</option>
            </select>

            <button
                id="generateWorkplaceQr"
                type="button"
                disabled>
                Generate QR Code
            </button>

        </div>

        <div class="qr-display">

            <h2 id="qrWorkplaceName">No QR Code Generated</h2>

            <div id="workplaceQrCode">
                <p style="color: #64748b;">
                    Your generated QR code will appear here.
                </p>
            </div>

            <p
                id="workplaceQrCountdown"
                class="qr-countdown"
                hidden>
                Expires in:
                <strong id="workplaceQrSeconds">60</strong>
                seconds
            </p>

            <p
                id="workplaceQrMessage"
                class="feedback-message"
                aria-live="polite">
                Select a workplace to begin.
            </p>

        </div>

        <p class="qr-note">
            Each QR code expires after 60 seconds and can only be
            successfully scanned once. Generating a new QR code
            invalidates the previous code for the selected workplace.
        </p>

    </section>

</main>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="../js/app.js?v=20261111-workplaceqr1"></script>

</body>
</html>
