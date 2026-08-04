<?php
// 1. DATABASE CONFIGURATION
$dbHost = 'localhost';
$dbUser = 'root';
$dbPass = '';
$dbName = 'logistics_db';

try {
    $pdo = new PDO("mysql:host=$dbHost", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName`");
    $pdo->exec("USE `$dbName`");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `receipts` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `tracking_no` VARCHAR(50) UNIQUE NOT NULL,
        `company_name` VARCHAR(100),
        `company_email` VARCHAR(100),
        `company_website` VARCHAR(100),
        `sender_name` VARCHAR(100),
        `sender_address` TEXT,
        `sender_phone` VARCHAR(50),
        `sender_origin` VARCHAR(100),
        `consignee_name` VARCHAR(100),
        `consignee_address` TEXT,
        `consignee_email` VARCHAR(100),
        `consignee_phone` VARCHAR(50),
        `delivery_date` VARCHAR(50),
        `payment_mode` VARCHAR(50),
        `transport_mode` VARCHAR(50),
        `currency` VARCHAR(10) DEFAULT 'USD',
        `status` VARCHAR(50) DEFAULT 'In Transit',
        `signature_data` LONGTEXT,
        `items_json` LONGTEXT,
        `total_amount` DECIMAL(12,2),
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $checkCol = $pdo->query("SHOW COLUMNS FROM `receipts` LIKE 'currency'");
    if (!$checkCol->fetch()) {
        $pdo->exec("ALTER TABLE `receipts` ADD `currency` VARCHAR(10) DEFAULT 'USD' AFTER `transport_mode`");
    }
} catch (PDOException $e) {
    die("Database Connection Error: " . $e->getMessage());
}

$activeReceipt = null;
$searchQuery = htmlspecialchars($_GET['search'] ?? '');

$currencySymbols = [
    'USD' => '$',
    'EUR' => '€',
    'GBP' => '£',
    'NGN' => '₦'
];

// 2. HANDLE FORM SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (!isset($_POST['action']) || $_POST['action'] === 'save_receipt')) {
    $companyName = htmlspecialchars($_POST['company_name'] ?? 'FDMExpress');
    $companyEmail = htmlspecialchars($_POST['company_email'] ?? 'customercare@fdmexprss.online');
    $companyWebsite = htmlspecialchars($_POST['company_website'] ?? 'https://fdmexprss.online');
    
    $trackingNo = 'FMS' . str_pad(mt_rand(1, 999999999), 9, '0', STR_PAD_LEFT);

    $senderName = htmlspecialchars($_POST['sender_name'] ?? '');
    $senderAddress = htmlspecialchars($_POST['sender_address'] ?? '');
    $senderPhone = htmlspecialchars($_POST['sender_phone'] ?? '');
    $senderOrigin = htmlspecialchars($_POST['sender_origin'] ?? '');

    $consigneeName = htmlspecialchars($_POST['consignee_name'] ?? '');
    $consigneeAddress = htmlspecialchars($_POST['consignee_address'] ?? '');
    $consigneeEmail = htmlspecialchars($_POST['consignee_email'] ?? '');
    $consigneePhone = htmlspecialchars($_POST['consignee_phone'] ?? '');

    $deliveryDate = htmlspecialchars($_POST['delivery_date'] ?? date('Y-m-d'));
    $paymentMode = htmlspecialchars($_POST['payment_mode'] ?? 'Paid');
    $transportMode = htmlspecialchars($_POST['transport_mode'] ?? 'Shipping');
    $currency = htmlspecialchars($_POST['currency'] ?? 'USD');
    $status = 'In Transit';
    $signatureData = $_POST['signature_data'] ?? '';

    $items = [];
    $totalAmount = 0;
    if (isset($_POST['items']) && is_array($_POST['items'])) {
        foreach ($_POST['items'] as $item) {
            if (!empty($item['product'])) {
                $cost = floatval($item['cost'] ?? 0);
                $totalAmount += $cost;
                $items[] = [
                    'qty' => intval($item['qty'] ?? 1),
                    'type' => htmlspecialchars($item['type'] ?? 'Shipping'),
                    'product' => htmlspecialchars($item['product']),
                    'desc' => htmlspecialchars($item['desc'] ?? ''),
                    'cost' => $cost
                ];
            }
        }
    }

    $stmt = $pdo->prepare("INSERT INTO receipts (
        tracking_no, company_name, company_email, company_website,
        sender_name, sender_address, sender_phone, sender_origin,
        consignee_name, consignee_address, consignee_email, consignee_phone,
        delivery_date, payment_mode, transport_mode, currency, status, signature_data, items_json, total_amount
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    $stmt->execute([
        $trackingNo, $companyName, $companyEmail, $companyWebsite,
        $senderName, $senderAddress, $senderPhone, $senderOrigin,
        $consigneeName, $consigneeAddress, $consigneeEmail, $consigneePhone,
        $deliveryDate, $paymentMode, $transportMode, $currency, $status, $signatureData, json_encode($items), $totalAmount
    ]);

    header("Location: ?search=" . urlencode($trackingNo));
    exit;
}

// 3. SEARCH / FETCH RECORD
if ($searchQuery !== '') {
    $stmt = $pdo->prepare("SELECT * FROM receipts WHERE tracking_no = ? LIMIT 1");
    $stmt->execute([$searchQuery]);
    $activeReceipt = $stmt->fetch();
}

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
$currentHost = $_SERVER['HTTP_HOST'];
$scriptName = $_SERVER['SCRIPT_NAME'];
$trackingUrl = $activeReceipt ? ($protocol . $currentHost . $scriptName . "?search=" . $activeReceipt['tracking_no']) : '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consignment Receipt & Tracking System</title>

    <!-- PWA Installability Metadata -->
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#0f172a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Logistics">

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Inter', sans-serif; }
        
        @media print {
            .no-print { display: none !important; }
            body { background: white !important; padding: 0 !important; }
            #receiptArea { box-shadow: none !important; border: none !important; padding: 0 !important; width: 100% !important; max-width: 100% !important; }
            details { display: block !important; }
            details > summary { display: none !important; }
            .tc-content { display: block !important; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-800 antialiased min-h-screen p-4 md:p-8">

    <div class="max-w-4xl mx-auto space-y-6">

        <!-- SEARCH HEADER & INSTALL BUTTON -->
        <div class="no-print bg-white rounded-xl border border-slate-200 p-4 shadow-sm flex flex-col md:flex-row justify-between items-center gap-4">
            <div class="flex items-center gap-3">
                <a href="consignment_receipt.php" class="font-bold text-slate-900 text-base">Logistics Manager</a>
                <button id="installAppBtn" class="hidden bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-2.5 py-1 rounded-md transition">
                    + Install App
                </button>
            </div>
            
            <form action="" method="GET" class="flex items-center gap-2 w-full md:w-auto">
                <input type="text" name="search" value="<?= $searchQuery ?>" placeholder="Enter Tracking ID" required class="bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-sm w-full md:w-64 focus:ring-2 focus:ring-blue-600 focus:outline-none">
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-medium text-sm px-4 py-2 rounded-lg transition">
                    Search
                </button>
            </form>
        </div>

        <?php if (!$activeReceipt): ?>

        <!-- FORM INTERFACE -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 md:p-8">
            <div class="flex justify-between items-center mb-6 pb-4 border-b border-slate-100">
                <div>
                    <h2 class="text-xl font-bold text-slate-900">Create Consignment Receipt</h2>
                    <p class="text-xs text-slate-500 mt-1">Generates a waybill with barcode, QR tracking, multi-currency support, and PDF/Print features.</p>
                </div>
            </div>
            
            <form action="" method="POST" id="receiptForm" class="space-y-6">
                <input type="hidden" name="action" value="save_receipt">
                <input type="hidden" name="signature_data" id="signatureInput">
                
                <!-- Company Info -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Company Name</label>
                        <input type="text" name="company_name" value="FDMExpress" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Company Email</label>
                        <input type="email" name="company_email" value="customercare@fdmexprss.online" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Website URL</label>
                        <input type="text" name="company_website" value="https://fdmexprss.online" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                    </div>
                </div>

                <!-- From / To Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="space-y-3 bg-slate-50 p-4 rounded-xl border border-slate-200">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 pb-1 border-b">From (Sender)</h3>
                        <input type="text" name="sender_name" placeholder="Sender Full Name" required class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                        <input type="text" name="sender_address" placeholder="Address / Country" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                        <input type="text" name="sender_phone" placeholder="Phone No." class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                        <input type="text" name="sender_origin" placeholder="Origin" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                    </div>

                    <div class="space-y-3 bg-slate-50 p-4 rounded-xl border border-slate-200">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 pb-1 border-b">To (Consignee)</h3>
                        <input type="text" name="consignee_name" placeholder="Consignee Full Name" required class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                        <input type="text" name="consignee_address" placeholder="Delivery Address" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                        <input type="email" name="consignee_email" placeholder="Consignee Email" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                        <input type="text" name="consignee_phone" placeholder="Consignee Phone" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                    </div>
                </div>

                <!-- Order Meta + Currency Selector -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-200">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Est. Delivery Date</label>
                        <input type="text" name="delivery_date" placeholder="e.g. 25-11-2026" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Payment Status</label>
                        <select name="payment_mode" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                            <option value="Paid">Paid</option>
                            <option value="Pending">Pending</option>
                            <option value="COD">Collect on Delivery</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Transport Mode</label>
                        <input type="text" name="transport_mode" value="Shipping" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Currency</label>
                        <select name="currency" class="w-full bg-white border border-slate-300 rounded-lg p-2.5 text-sm font-semibold">
                            <option value="USD">USD ($)</option>
                            <option value="EUR">EUR (€)</option>
                            <option value="GBP">GBP (£)</option>
                            <option value="NGN">NGN (₦)</option>
                        </select>
                    </div>
                </div>

                <!-- Items Section -->
                <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-3">
                    <div class="flex justify-between items-center border-b border-slate-200 pb-2">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Shipment Details</h3>
                        <button type="button" onclick="addShipmentRow()" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs px-3 py-1.5 rounded-lg transition shadow-sm">
                            + Add Shipment Row
                        </button>
                    </div>

                    <div id="shipmentContainer" class="space-y-2">
                        <div class="shipment-row grid grid-cols-12 gap-2 items-center">
                            <input type="number" name="items[0][qty]" value="1" placeholder="Qty" class="col-span-1 bg-white border border-slate-300 rounded-lg p-2 text-sm">
                            <input type="text" name="items[0][type]" value="Shipping" placeholder="Type" class="col-span-3 bg-white border border-slate-300 rounded-lg p-2 text-sm">
                            <input type="text" name="items[0][product]" value="Box" placeholder="Product" class="col-span-3 bg-white border border-slate-300 rounded-lg p-2 text-sm">
                            <input type="text" name="items[0][desc]" value="Delivered" placeholder="Description" class="col-span-3 bg-white border border-slate-300 rounded-lg p-2 text-sm">
                            <input type="number" step="0.01" name="items[0][cost]" value="8000" placeholder="Cost" class="col-span-2 bg-white border border-slate-300 rounded-lg p-2 text-sm">
                        </div>
                    </div>
                </div>

                <!-- Digital Signature Pad -->
                <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-2">
                    <div class="flex justify-between items-center border-b border-slate-200 pb-2">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Authorized Agent / Customer Signature</h3>
                        <button type="button" id="clearSignature" class="text-xs text-red-600 font-semibold hover:underline">Clear Canvas</button>
                    </div>
                    <div class="w-full bg-white rounded-lg border border-slate-300 overflow-hidden flex justify-center">
                        <canvas id="signaturePad" width="500" height="150" class="touch-none cursor-crosshair w-full max-w-lg"></canvas>
                    </div>
                    <p class="text-[11px] text-slate-400 text-center">Draw your signature above using your mouse, trackpad, or touchscreen.</p>
                </div>

                <button type="submit" class="w-full bg-slate-900 hover:bg-slate-800 text-white font-semibold py-3.5 rounded-xl transition shadow-md">
                    Save Record & Generate Receipt
                </button>
            </form>
        </div>

        <?php else: ?>

        <?php 
            $currSymbol = $currencySymbols[$activeReceipt['currency'] ?? 'USD'] ?? '$'; 
        ?>

        <!-- RECEIPT VIEW OUTPUT + ACTION TOOLBAR -->
        <div class="no-print mb-4 flex flex-wrap justify-between items-center gap-3">
            <a href="consignment_receipt.php" class="text-sm font-semibold text-slate-600 hover:text-slate-900 transition">
                ← Create New Receipt
            </a>
            
            <div class="flex flex-wrap gap-2">
                <button onclick="downloadPDF()" class="bg-slate-800 hover:bg-slate-900 text-white px-3.5 py-2 rounded-xl font-semibold text-sm transition">
                    Download PDF
                </button>

                <button onclick="window.print()" class="bg-slate-200 hover:bg-slate-300 text-slate-800 px-3.5 py-2 rounded-xl font-semibold text-sm transition">
                    Print
                </button>
            </div>
        </div>

        <div id="receiptArea" class="bg-white p-10 md:p-14 rounded-2xl border border-slate-200 shadow-xl text-slate-800 relative space-y-6">
            
            <div class="flex justify-between items-start border-b border-slate-200 pb-6">
                <div>
                    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">
                        <span class="text-blue-900"><?= substr($activeReceipt['company_name'], 0, 3) ?></span><span class="text-red-600"><?= substr($activeReceipt['company_name'], 3) ?></span>
                    </h1>
                    <p class="text-xs uppercase font-bold tracking-widest text-slate-400 mt-1">Consignment & Waybill Record</p>
                </div>
                <div class="text-right">
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Tracking Identification</p>
                    <p class="text-xl font-mono font-bold text-red-600 tracking-tight mt-0.5"><?= $activeReceipt['tracking_no'] ?></p>
                </div>
            </div>

            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 px-5 flex flex-wrap justify-between items-center text-xs">
                <div><span class="text-slate-400 font-medium">Provider:</span> <strong class="text-slate-800"><?= $activeReceipt['company_name'] ?></strong></div>
                <div><span class="text-slate-400 font-medium">Email:</span> <strong class="text-slate-800"><?= $activeReceipt['company_email'] ?></strong></div>
                <div><span class="text-slate-400 font-medium">Web:</span> <strong class="text-slate-800"><?= $activeReceipt['company_website'] ?></strong></div>
            </div>

            <div class="grid grid-cols-12 gap-6 text-xs">
                <div class="col-span-4 bg-slate-50 p-4 rounded-xl border border-slate-100 space-y-1.5">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-blue-900">From (Sender)</p>
                    <p class="text-base font-bold text-slate-900"><?= $activeReceipt['sender_name'] ?></p>
                    <p class="text-slate-600"><span class="font-semibold text-slate-800">Address:</span> <?= $activeReceipt['sender_address'] ?></p>
                    <p class="text-slate-600"><span class="font-semibold text-slate-800">Phone:</span> <?= $activeReceipt['sender_phone'] ?></p>
                    <p class="text-slate-600"><span class="font-semibold text-slate-800">Origin:</span> <?= $activeReceipt['sender_origin'] ?></p>
                </div>

                <div class="col-span-5 bg-slate-50 p-4 rounded-xl border border-slate-100 space-y-1.5">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-blue-900">To (Consignee)</p>
                    <p class="text-base font-bold text-slate-900"><?= $activeReceipt['consignee_name'] ?></p>
                    <p class="text-slate-600"><span class="font-semibold text-slate-800">Address:</span> <?= $activeReceipt['consignee_address'] ?></p>
                    <p class="text-slate-600"><span class="font-semibold text-slate-800">Email:</span> <?= $activeReceipt['consignee_email'] ?></p>
                    <p class="text-slate-600"><span class="font-semibold text-slate-800">Phone:</span> <?= $activeReceipt['consignee_phone'] ?></p>
                </div>

                <!-- Combined Barcode & Live Tracking QR Code -->
                <div class="col-span-3 text-right flex flex-col justify-between items-end">
                    <div class="flex items-center gap-3 mb-2">
                        <div id="qrcode" class="border p-1 rounded bg-white shadow-xs"></div>
                        <svg id="barcode"></svg>
                    </div>
                    <div class="space-y-1">
                        <p><span class="text-slate-400 font-medium">Est. Delivery:</span> <span class="font-semibold"><?= $activeReceipt['delivery_date'] ?></span></p>
                        <p><span class="text-slate-400 font-medium">Transport:</span> <span class="font-semibold"><?= $activeReceipt['transport_mode'] ?></span></p>
                        <p><span class="text-slate-400 font-medium">Status:</span> <span class="font-bold text-blue-900 uppercase"><?= $activeReceipt['status'] ?></span></p>
                    </div>
                </div>
            </div>

            <!-- Items Table -->
            <?php $items = json_decode($activeReceipt['items_json'], true) ?: []; ?>
            <div class="overflow-hidden rounded-xl border border-slate-200">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200 uppercase tracking-wider">
                        <tr>
                            <th class="py-3 px-4">Qty</th>
                            <th class="py-3 px-4">Type</th>
                            <th class="py-3 px-4">Product</th>
                            <th class="py-3 px-4">Description</th>
                            <th class="py-3 px-4 text-right">Cost (<?= $activeReceipt['currency'] ?>)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        <?php foreach ($items as $item): ?>
                        <tr>
                            <td class="py-3.5 px-4 font-mono font-medium"><?= $item['qty'] ?></td>
                            <td class="py-3.5 px-4"><?= $item['type'] ?></td>
                            <td class="py-3.5 px-4 font-semibold text-slate-900"><?= $item['product'] ?></td>
                            <td class="py-3.5 px-4 text-slate-500"><?= $item['desc'] ?></td>
                            <td class="py-3.5 px-4 text-right font-mono font-bold text-slate-900"><?= $currSymbol . number_format($item['cost'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="bg-slate-50 px-4 py-3 border-t border-slate-200 flex justify-end items-center gap-4">
                    <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Value (<?= $activeReceipt['currency'] ?>):</span>
                    <span class="text-base font-mono font-extrabold text-slate-900"><?= $currSymbol . number_format($activeReceipt['total_amount'], 2) ?></span>
                </div>
            </div>

            <!-- Badges & Signature Display -->
            <div class="grid grid-cols-2 gap-6 items-end pt-4 border-t border-slate-200">
                <div>
                    <p class="font-bold text-xs uppercase tracking-wider text-slate-400 mb-2">Verified Payment Gateways</p>
                    <div class="border border-slate-200 rounded-xl p-3 inline-block bg-slate-50">
                        <div class="flex items-center gap-3 text-xs font-bold text-slate-600 mb-1.5">
                            <span class="border border-slate-300 px-1.5 py-0.5 rounded text-[10px] bg-white text-blue-900">GeoTrust</span>
                            <span class="text-blue-800 italic">VISA</span>
                            <span class="text-red-600">MasterCard</span>
                            <span class="text-blue-600 italic">PayPal</span>
                        </div>
                        <div class="text-[9px] text-slate-400 font-semibold border-t border-slate-200 pt-1.5 flex items-center justify-between">
                            <span>256-BIT SSL ENCRYPTION</span>
                            <span class="text-emerald-600 font-bold">✓ SECURED</span>
                        </div>
                    </div>
                </div>

                <div class="text-right space-y-2">
                    <div class="flex flex-col items-end">
                        <p class="font-semibold text-xs text-slate-500 mb-1">Authorized Signature</p>
                        <?php if (!empty($activeReceipt['signature_data'])): ?>
                            <img src="<?= $activeReceipt['signature_data'] ?>" alt="Signature" class="h-12 max-w-[180px] object-contain border-b border-slate-300 pb-1">
                        <?php else: ?>
                            <p class="text-xs italic text-slate-400 border-b border-slate-300 pb-1 px-4">No Digital Signature</p>
                        <?php endif; ?>
                        <span class="font-mono text-[9px] text-slate-400 mt-1"><?= $activeReceipt['created_at'] ?></span>
                    </div>
                </div>
            </div>

            <!-- Terms & Conditions Clause Section -->
            <div class="pt-4 border-t border-slate-200">
                <details open class="group text-[10px] text-slate-500 bg-slate-50 border border-slate-200 rounded-xl p-3">
                    <summary class="font-bold uppercase tracking-wider text-slate-700 cursor-pointer flex justify-between items-center select-none">
                        <span>Terms, Liabilities & Insurance Policy</span>
                        <span class="no-print text-xs group-open:rotate-180 transition-transform">▼</span>
                    </summary>
                    <div class="tc-content mt-2 space-y-1.5 leading-relaxed border-t border-slate-200 pt-2 text-slate-500">
                        <p><strong>1. Limitation of Liability:</strong> Carrier responsibility for lost, damaged, or delayed cargo is strictly limited to standard regulatory tariffs or declared insured values submitted prior to transit departure.</p>
                        <p><strong>2. Claims & Return Policy:</strong> Inspections must occur upon physical receipt. Any discrepancies, damages, or missing packages must be formally documented on this waybill or lodged within 7 working days of final delivery.</p>
                        <p><strong>3. Insurance Policy:</strong> Standard transport coverage applies to verified line items up to the stated total shipment valuation. Perishable, illegal, or hazardous goods transported without explicit declaration void insurance clauses.</p>
                    </div>
                </details>
            </div>

        </div>

        <script>
            // Barcode Initialization
            JsBarcode("#barcode", "<?= $activeReceipt['tracking_no'] ?>", {
                format: "CODE128", width: 1.1, height: 32, displayValue: true, fontSize: 9, margin: 0
            });

            // Live Tracking QR Code Initialization
            new QRCode(document.getElementById("qrcode"), {
                text: "<?= $trackingUrl ?>",
                width: 48,
                height: 48,
                colorDark: "#0f172a",
                colorLight: "#ffffff",
                correctLevel: QRCode.CorrectLevel.M
            });

            function downloadPDF() {
                const element = document.getElementById('receiptArea');
                html2pdf().set({
                    margin: 0.3,
                    filename: 'Consignment_<?= $activeReceipt['tracking_no'] ?>.pdf',
                    image: { type: 'jpeg', quality: 0.98 },
                    html2canvas: { scale: 2 },
                    jsPDF: { unit: 'in', format: 'letter', orientation: 'portrait' }
                }).from(element).save();
            }
        </script>

        <?php endif; ?>

    </div>

    <script>
        // PWA Registration & Install Handler
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('sw.js');
        }

        let deferredPrompt;
        const installBtn = document.getElementById('installAppBtn');

        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferredPrompt = e;
            if (installBtn) {
                installBtn.classList.remove('hidden');
            }
        });

        if (installBtn) {
            installBtn.addEventListener('click', async () => {
                if (deferredPrompt) {
                    deferredPrompt.prompt();
                    const { outcome } = await deferredPrompt.userChoice;
                    if (outcome === 'accepted') {
                        installBtn.classList.add('hidden');
                    }
                    deferredPrompt = null;
                }
            });
        }

        // Signature Pad Initialization
        const canvas = document.getElementById('signaturePad');
        if (canvas) {
            const signaturePad = new SignaturePad(canvas, {
                backgroundColor: 'rgb(255, 255, 255)',
                penColor: 'rgb(15, 23, 42)'
            });

            document.getElementById('clearSignature').addEventListener('click', () => {
                signaturePad.clear();
            });

            document.getElementById('receiptForm').addEventListener('submit', () => {
                if (!signaturePad.isEmpty()) {
                    document.getElementById('signatureInput').value = signaturePad.toDataURL();
                }
            });
        }

        let shipmentIndex = 1;
        function addShipmentRow() {
            const container = document.getElementById('shipmentContainer');
            if(!container) return;
            const row = document.createElement('div');
            row.className = 'shipment-row grid grid-cols-12 gap-2 items-center';
            row.innerHTML = `
                <input type="number" name="items[${shipmentIndex}][qty]" value="1" placeholder="Qty" class="col-span-1 bg-white border border-slate-300 rounded-lg p-2 text-sm">
                <input type="text" name="items[${shipmentIndex}][type]" value="Shipping" placeholder="Type" class="col-span-3 bg-white border border-slate-300 rounded-lg p-2 text-sm">
                <input type="text" name="items[${shipmentIndex}][product]" placeholder="Product" class="col-span-3 bg-white border border-slate-300 rounded-lg p-2 text-sm" required>
                <input type="text" name="items[${shipmentIndex}][desc]" placeholder="Description" class="col-span-3 bg-white border border-slate-300 rounded-lg p-2 text-sm">
                <input type="number" step="0.01" name="items[${shipmentIndex}][cost]" placeholder="Cost" class="col-span-2 bg-white border border-slate-300 rounded-lg p-2 text-sm" required>
            `;
            container.appendChild(row);
            shipmentIndex++;
        }
    </script>
</body>
</html>