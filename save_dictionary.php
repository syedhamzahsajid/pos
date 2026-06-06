<?php
// 1. Save the new translations to the dictionary
if (isset($_POST['translations'])) {
    $stmt = $conn->prepare("INSERT IGNORE INTO urdu_words_dictionary (english_word, urdu_word) VALUES (?, ?)");
    foreach ($_POST['translations'] as $eng => $urdu) {
        $urdu = trim($urdu);
        if (!empty($urdu)) {
            $stmt->bind_param("ss", $eng, $urdu);
            $stmt->execute();
        }
    }
    $stmt->close();
}

// 2. AUTO-UPDATE PRODUCTS: Fix all products missing Urdu names using the dictionary
// Get all dictionary words mapped out for memory-efficient replacing
$dictionary = [];
$res = $conn->query("SELECT english_word, urdu_word FROM urdu_words_dictionary");
while($row = $res->fetch_assoc()) {
    $dictionary[$row['english_word']] = $row['urdu_word'];
}

// Fetch products that need Urdu names
$prod_res = $conn->query("SELECT product_id, name FROM products WHERE name_urdu IS NULL OR name_urdu = '' OR name_urdu = name");
$update_stmt = $conn->prepare("UPDATE products SET name_urdu = ? WHERE product_id = ?");

while ($prod = $prod_res->fetch_assoc()) {
    $eng_name = $prod['name'];
    // Break the product name down into lowercase pieces
    $words = explode(' ', strtolower($eng_name));
    $urdu_pieces = [];

    foreach ($words as $word) {
        // Clean punctuation from word check
        $clean_word = preg_replace('/[^a-zA-Z]/', '', $word);
        
        // If the word exists in our dictionary, use the Urdu translation
        if (isset($dictionary[$clean_word])) {
            $urdu_pieces[] = $dictionary[$clean_word];
        } else {
            // If it's a model number like '70' or an untranslated brand, keep the English word
            $urdu_pieces[] = $word; 
        }
    }

    // Combine them back into a single sentence
    $compiled_urdu_name = implode(' ', $urdu_pieces);

    // Update the product record
    $update_stmt->bind_param("si", $compiled_urdu_name, $prod['product_id']);
    $update_stmt->execute();
}
$update_stmt->close();

header("Location: missing_translations.php?success=1");
exit;
?>