<?php

include 'db_connect.php';



// --- Validate sale_id ---

if (!isset($_GET['sale_id']) || !is_numeric($_GET['sale_id'])) {

    die("Invalid sale ID.");

}

$sale_id = intval($_GET['sale_id']);



// --- Fetch Sale Info (with customer balance) ---

$sale_sql = "

    SELECT 

        s.sale_id, 

        c.name AS customer_name, 

        c.account_balance,

        s.sale_date, 

        s.total_amount, 

        s.paid_amount, 

        s.balance

    FROM sales s

    JOIN customers c ON s.customer_id = c.customer_id

    WHERE s.sale_id = $sale_id

";

$sale_result = $conn->query($sale_sql);

if ($sale_result->num_rows === 0) die("Invoice not found.");

$sale = $sale_result->fetch_assoc();



// --- Fetch Items (🌟 MODIFIED: Organized dynamically by Category sort priorities) ---

$item_sql = "

    SELECT 

        p.name,

        p.name_urdu,

        COALESCE(NULLIF(p.name_urdu, ''), p.name) AS product_name,

        si.quantity, 

        si.sold_price

    FROM sale_items si

    JOIN products p ON si.product_id = p.product_id

    LEFT JOIN categories c ON p.category_id = c.category_id

    WHERE si.sale_id = $sale_id

    ORDER BY c.sort_order ASC, c.category_name ASC, p.name ASC

";

$item_result = $conn->query($item_sql);

$items = $item_result->fetch_all(MYSQLI_ASSOC);



// --- Warranty Function (supports both English + Urdu names) ---

function getWarrantyText($items) {

    $warrantyMessages = [];



    foreach ($items as $item) {

        $name_en = strtolower($item['name'] ?? '');

        $name_urdu = strtolower($item['name_urdu'] ?? '');

        $combined = strtolower($item['product_name']);



        // Tyre

        if (

            strpos($name_en, 'tyre') !== false ||

            strpos($combined, 'tyre') !== false ||

            strpos($name_urdu, 'ٹائر') !== false

        ) {

            $warrantyMessages[] = "ٹائر کی گارنٹی 6 مہینے ھے/آدھی گڈی تک۔



            - جالی کریک ھو جائے 

            - ٹائر پھول جائے 

            - کٹ لگا / آر پار ھوا ٹائر کابل کلیم نہ ھوگا

            - ٹیوب کی گارنٹی لائف ٹائم ھے جوڑ لیک کر جائے یا ٹوٹی لیک کر جائے لیکن پنچر نہ لگا ھو پنچر میں چلی نہ ھو اور ٹوٹی اتری نہ ھو۔

            - حتمی فیصلہ کمپنی کا ہوگا";

        }



        // Light

        if (

            strpos($name_en, 'tube') !== false ||

            strpos($combined, 'tube') !== false ||

            strpos($name_urdu, 'ٹیوب') !== false

        ) {

            $warrantyMessages[] = "- ٹیوب کی گارنٹی لائف ٹائم ھے جوڑ لیک کر جائے یا ٹوٹی لیک کر جائے لیکن پنچر نہ لگا ھو پنچر میں چلی نہ ھو اور ٹوٹی اتری نہ ھو۔

            - حتمی فیصلہ کمپنی کا ہوگ";

        }

    }

    // Remove duplicates

    $warrantyMessages = array_unique($warrantyMessages);

    return implode("<br>", $warrantyMessages);

}



// --- Prepare Warranty Info ---

$warrantyText = getWarrantyText($items);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<title>Invoice #<?php echo $sale['sale_id']; ?></title>



<style>

@import url("https://fonts.googleapis.com/css2?family=Montserrat&family=Noto+Nastaliq+Urdu:wght@600&display=swap");



/* =========================

   PAGE SETTINGS

========================= */

@page {

    size: 58mm auto;

    margin: 3mm;

}



/* =========================

   BODY

========================= */

body {

    font-family: Arial, sans-serif;

    width: 52mm;

    margin: 0 auto;

    padding: 0;

    font-size: 13px;

    color: #000;

    background: #fff;

}



/* =========================

   URDU FONT

========================= */

.fm-urdu {

    font-family: "Noto Nastaliq Urdu", serif;

    line-height: 1.8;

}



/* =========================

   CONTAINER

========================= */

.container {

    padding: 2px;

}



/* =========================

   TEXT

========================= */

.text-center {

    text-align: center;

}



h3, h4, p {

    margin: 2px 0;

}



small {

    font-size: 11px;

}



/* =========================

   HR LINE

========================= */

hr {

    border: 0;

    border-top: 1px dashed #000;

    margin: 5px 0;

}



/* =========================

   TABLE

========================= */

table {

    width: 100%;

    border-collapse: collapse;

    border: 1px solid #000;

    margin-top: 3px;

}



th, td {

    border: 1px solid #000;

    padding: 3px;

    font-size: 11px;

    vertical-align: top;

    word-break: break-word;

}



th {

    background: #f2f2f2;

    font-weight: bold;

    text-align: center;

}



td:nth-child(2) {

    text-align: center;

}



td:nth-child(3),

td:nth-child(4) {

    text-align: right;

}



/* =========================

   TOTAL ROWS

========================= */

.total {

    font-weight: bold;

}



/* =========================

   WARRANTY BOX

========================= */

.warranty-box {

    font-size: 10px;

    border: 1px dashed #000;

    padding: 4px;

    margin-top: 5px;

}



/* =========================

   FOOTER

========================= */

.footer {

    margin-top: 5px;

    text-align: center;

    border-top: 1px dashed #000;

    padding-top: 4px;

    font-size: 11px;

}



/* =========================

   PRINT SETTINGS

========================= */

@media print {



    html, body {

        width: 58mm;

    }



    .no-print {

        display: none !important;

    }



    body {

        -webkit-print-color-adjust: exact;

        print-color-adjust: exact;

    }

}

</style>

</head>

<body>
    <a href="javascript:void(0)" 
   onclick="sendWhatsapp()"
   style="
   display:block;
   background:#25D366;
   color:#fff;
   text-align:center;
   padding:12px;
   margin:10px;
   text-decoration:none;
   border-radius:5px;
   font-weight:bold;
   ">
Download image </a>

<div class="container" id="invoice">

    <div class="text-center">
        
        

        <h3 style="margin:0;">Zahid Autos</h3>

        <small>Invoice #: <?php echo $sale['sale_id']; ?></small><br>

        <small>Date: <?php echo $sale['sale_date']; ?></small><br>

        <h4><?php echo htmlspecialchars($sale['customer_name']); ?></h4>

    </div>

    <hr>



    <table class="table table-bordered">

        <thead>

            <tr>

                <th style="width:40%;">Item</th>

                <th style="width:15%; text-align:center;">Qty</th>

                <th style="width:20%; text-align:right;">Rate</th>

                <th style="width:25%; text-align:right;">Total</th>

            </tr>

        </thead>

        <tbody>

            <?php foreach ($items as $item): ?>

            <tr>

                <td class="fm-urdu"><?php echo htmlspecialchars($item['product_name']); ?></td>

                <td style="text-align:center;"><?php echo $item['quantity']; ?></td>

                <td><?php echo number_format($item['sold_price'], 0); ?></td>

                <td><?php echo number_format($item['quantity'] * $item['sold_price'], 0); ?></td>

            </tr>

            <?php endforeach; ?>

        </tbody>

    </table>



    <hr>

    <table class="table table-bordered">

        <tr>

            <td class="total">Subtotal</td>

            <td class="total" style="text-align:right;"><?php echo number_format($sale['total_amount'], 0); ?></td>

        </tr>

        <tr>

            <td>Received</td>

            <td style="text-align:right;"><?php echo number_format($sale['paid_amount'], 0); ?></td>

        </tr>

        <tr>

            <td>Invoice Balance</td>

            <td style="text-align:right;"><?php echo number_format($sale['balance'], 0); ?></td>

        </tr>

        <tr>

            <td>Customer Balance</td>

            <td style="text-align:right;"><?php echo number_format($sale['account_balance'], 0); ?></td>

        </tr>

    </table>



    <?php if (!empty($warrantyText)): ?>

    <hr>

    <div style="font-size:13px;">

        <strong>Warranty Info:</strong><br>

        <div style="font-size:10px" class="fm-urdu"> <?php echo $warrantyText; ?></div>    

    </div>

    <?php endif; ?>



    <hr>

    <div class="footer">

        <p>📞 0300 800 63 75</p>

        <p>📞 0316 0 712 712</p>

        <p>Thank you for your purchase!</p>

    </div>

</div>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script>

async function sendWhatsapp(){

    const invoice = document.getElementById('invoice');

    // Generate canvas
    const canvas = await html2canvas(invoice,{
        scale:3,
        useCORS:true
    });

    // Convert to blob
    canvas.toBlob(function(blob){

        // Create file url
        const url = URL.createObjectURL(blob);

        // Download image
        const a = document.createElement('a');

        a.href = url;

        a.download = 'invoice_<?php echo $sale_id; ?>.png';

        document.body.appendChild(a);

        a.click();

        document.body.removeChild(a);

        // Release memory
        URL.revokeObjectURL(url);


    }, 'image/png');

}

</script>

</body>

</html>



