<?php
session_start();
include 'db_connect.php'; // mysqli connection

// --- Helper: Function to parse out single words requiring dictionary matching ---
function getMissingDictionaryWords($conn) {
    // 1. Fetch items missing Urdu names
    $query = "SELECT LOWER(`name`) as eng_name FROM `products` WHERE `name_urdu` IS NULL OR TRIM(`name_urdu`) = '' OR `name_urdu` = `name`";
    $result = $conn->query($query);
    
    $all_words = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $name = $row['eng_name'];
            
            // IF THE NAME CONTAINS SCRAMBLED URDU (Mojibake like Ø, Ù, Û), 
            // WE STRIP THOSE CHARACTERS OUT SO THEY DON'T CLUTTER YOUR DICTIONARY
            $clean_name = preg_replace('/[øùúûýª²³¹ºáâãäåæçèéêëìíîïðñòóôõö×÷øùúûüýþÿ]/u', '', $name);
            
            // Clean out regular punctuation/special chars to leave only clean English words
            $clean_name = preg_replace('/[^a-zA-Z\s]/', '', $clean_name);
            
            $words = explode(' ', $clean_name);
            foreach ($words as $word) {
                $word = trim($word);
                
                // Skip single letters, numbers, or words that got mangled down to nothing
                if (strlen($word) > 2 && !is_numeric($word)) { 
                    $all_words[$word] = true; 
                }
            }
        }
    }
    
    if (empty($all_words)) return [];

    // 2. Fetch terms that already exist in the user's dictionary
    $existing_words = [];
    $dict_query = "SELECT `english_word` FROM `urdu_words_dictionary`";
    $dict_result = $conn->query($dict_query);
    if ($dict_result) {
        while ($dict_row = $dict_result->fetch_assoc()) {
            $existing_words[$dict_row['english_word']] = true;
        }
    }

    // 3. Return array filtering out words that are already defined
    $missing_words = [];
    foreach (array_keys($all_words) as $w) {
        if (!isset($existing_words[$w])) {
            $missing_words[] = $w;
        }
    }
    
    sort($missing_words);
    return $missing_words;
}

// --- Handle Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['translations'])) {
    // 1. Bulk save new translations to dictionary mapping
    $stmt = $conn->prepare("INSERT IGNORE INTO urdu_words_dictionary (english_word, urdu_word) VALUES (?, ?)");
    foreach ($_POST['translations'] as $eng => $urdu) {
        $urdu = trim($urdu);
        $eng = trim(strtolower($eng));
        if (!empty($urdu) && !empty($eng)) {
            $stmt->bind_param("ss", $eng, $urdu);
            $stmt->execute();
        }
    }
    $stmt->close();

    // 2. Auto-Update products matching those words
    $dictionary = [];
    $res = $conn->query("SELECT english_word, urdu_word FROM urdu_words_dictionary");
    if ($res) {
        while($row = $res->fetch_assoc()) {
            $dictionary[$row['english_word']] = $row['urdu_word'];
        }
    }

    // Process matching updates for untranslated rows
    $prod_res = $conn->query("SELECT product_id, name FROM products WHERE name_urdu IS NULL OR TRIM(`name_urdu`) = '' OR name_urdu = name");
    if ($prod_res && $prod_res->num_rows > 0) {
        $update_stmt = $conn->prepare("UPDATE products SET name_urdu = ? WHERE product_id = ?");
        
        while ($prod = $prod_res->fetch_assoc()) {
            $eng_name = $prod['name'];
            
            // CRITICAL FIX: Strip Mojibake out of strings here too so it doesn't leave blank gaps!
            $clean_eng_name = preg_replace('/[øùúûýª²³¹ºáâãäåæçèéêëìíîïðñòóôõö×÷øùúûüýþÿ]/u', '', $eng_name);
            
            $words = explode(' ', $clean_eng_name);
            $urdu_pieces = [];

            foreach ($words as $word) {
                $word = trim($word);
                if (empty($word)) continue;

                // Strip trailing/leading symbols to cleanly match dictionary lookups
                $clean_word = strtolower(preg_replace('/[^a-zA-Z]/', '', $word));
                
                if (isset($dictionary[$clean_word])) {
                    $urdu_pieces[] = $dictionary[$clean_word];
                } else {
                    // Keep original (numbers, cleanly formatted tags like CD70, 125, Edge)
                    $urdu_pieces[] = $word; 
                }
            }

            if (!empty($urdu_pieces)) {
                $compiled_urdu_name = implode(' ', $urdu_pieces);
                $update_stmt->bind_param("si", $compiled_urdu_name, $prod['product_id']);
                $update_stmt->execute();
            }
        }
        $update_stmt->close();
    }

    header("Location: dictionary.php?success=updated");
    exit();
}

$missing = getMissingDictionaryWords($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Urdu Word Dictionary</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .urdu-input { font-family: 'Noto Nastaliq Urdu', sans-serif; text-align: right; font-size: 1.1rem; }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container mt-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1><i class="fas fa-book text-primary"></i> Urdu Translation Dictionary</h1>
        <a href="inventory.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back to Inventory</a>
    </div>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">Dictionary updated and matching items auto-translated instantly!</div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">
            <h5 class="card-title mb-0">Missing Words Found in Bill-Generated Items</h5>
        </div>
        <div class="card-body">
            <?php if (empty($missing)): ?>
                <div class="text-center py-4">
                    <i class="fas fa-check-circle text-success fa-3x mb-3"></i>
                    <p class="lead">All words have translations! No missing terms found.</p>
                </div>
            <?php else: ?>
                <p class="text-muted">Type the Urdu equivalent for these terms. You can press <strong>TAB</strong> to go to the next entry quickly.</p>
                
                <form action="dictionary.php" method="POST">
                    <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                        <table class="table table-bordered table-striped align-middle">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th style="width: 40%;">English Word Base</th>
                                    <th style="width: 60%;">Urdu Translation Mapping</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($missing as $word): ?>
                                <tr>
                                    <td><strong class="text-secondary"><?php echo htmlspecialchars($word); ?></strong></td>
                                    <td>
                                        <input type="text" name="translations[<?php echo htmlspecialchars($word); ?>]" class="form-control urdu-input" placeholder="یہاں اردو لکھیں" dir="rtl">
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4 text-end">
                        <button type="submit" class="btn btn-success btn-lg">
                            <i class="fas fa-save"></i> Save All & Auto-Translate Stock
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>