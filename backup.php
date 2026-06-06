<?php
/**
 * Automated Database Backup and Download Script
 * Flawless Portable Edition (Matches native phpMyAdmin structural sequencing)
 */

// Prevent any accidental whitespace or echo output before sending headers
ob_start();

// 1. Include your existing database connection file
require_once 'db_connect.php'; 

// Verify that the connection variable ($conn) exists
if (!isset($conn) || !$conn instanceof mysqli) {
    die("Database connection failed. Please check your db_connect.php file.");
}

// Ensure the character set matches your connection settings for Urdu support
mysqli_set_charset($conn, "utf8mb4");

// Increase system execution metrics for larger database dumps
set_time_limit(300);
ini_set('memory_limit', '512M');

// Fetch the current database name dynamically for filename purposes only
$dbNameResult = mysqli_query($conn, "SELECT DATABASE()");
$dbNameRow = mysqli_fetch_row($dbNameResult);
$currentDb = !empty($dbNameRow[0]) ? $dbNameRow[0] : 'database_backup';

// 2. Initialize SQL structure header without forcing specific database hooks
$sqlOutput = "-- POS Database Backup SQL Dump\n";
$sqlOutput .= "-- Generated Time: " . date('M d, Y \a\t h:i A') . "\n";
$sqlOutput .= "-- Exported From Database: `" . $currentDb . "`\n";
$sqlOutput .= "-- --------------------------------------------------------\n\n";

$sqlOutput .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
$sqlOutput .= "START TRANSACTION;\n";
$sqlOutput .= "SET time_zone = \"+00:00\";\n\n";

// 3. Retrieve all tables present in the database
$tables = [];
$result = mysqli_query($conn, "SHOW TABLES");
while ($row = mysqli_fetch_row($result)) {
    $tables[] = $row[0];
}

$alterStatements = []; // Store AUTO_INCREMENT and Constraints for the bottom of the file

// 4. Process individual table schemas and system datasets
foreach ($tables as $table) {
    $sqlOutput .= "-- --------------------------------------------------------\n";
    $sqlOutput .= "-- Table structure for table `$table`\n";
    $sqlOutput .= "-- --------------------------------------------------------\n\n";
    
    $sqlOutput .= "DROP TABLE IF EXISTS `$table`;\n";
    
    // Fetch individual table structural creation syntax exactly as MySQL intended
    $structureResult = mysqli_query($conn, "SHOW CREATE TABLE `$table`");
    $structureRow = mysqli_fetch_row($structureResult);
    $tableDef = $structureRow[1];

    // FIX: Parse out AUTO_INCREMENT value from table settings line to cleanly declare it at the bottom
    if (preg_match('/AUTO_INCREMENT=(\d+)/i', $tableDef, $aiMatches)) {
        $alterStatements[] = "ALTER TABLE `$table` MODIFY `" . $table . "_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=" . $aiMatches[1] . ";";
        // Remove active AUTO_INCREMENT engine property from immediate string execution
        $tableDef = preg_replace('/AUTO_INCREMENT=\d+/i', '', $tableDef);
    }

    // FIX: Extract constraints out of the structural layout to prevent sequence generation errors
    if (preg_match_all('/,\s*(CONSTRAINT\s+`[^`]+`\s+FOREIGN\s+KEY\s+.*?)(?=,|\s*\))/i', $tableDef, $matches)) {
        foreach ($matches[1] as $constraintRule) {
            $alterStatements[] = "ALTER TABLE `$table` ADD " . trim($constraintRule) . ";";
        }
        // Safely strip the constraint from the immediate table query
        $tableDef = preg_replace('/,\s*CONSTRAINT\s+`[^`]+`\s+FOREIGN\s+KEY\s+.*?((?=,)|(?=\s*\)))/i', '', $tableDef);
    }

    $sqlOutput .= $tableDef . ";\n\n";
    
    // Fetch data records for insertion queries
    $sqlOutput .= "-- Dumping data for table `$table`\n";
    $dataResult = mysqli_query($conn, "SELECT * FROM `$table`");
    $fieldsCount = mysqli_num_fields($dataResult);
    
    $hasRows = false;
    while ($rowData = mysqli_fetch_row($dataResult)) {
        if (!$hasRows) {
            $sqlOutput .= "INSERT INTO `$table` VALUES \n";
            $hasRows = true;
        } else {
            $sqlOutput .= ",\n";
        }
        
        $sqlOutput .= "(";
        for ($i = 0; $i < $fieldsCount; $i++) {
            if (isset($rowData[$i])) {
                $value = mysqli_real_escape_string($conn, $rowData[$i]);
                $value = str_replace("\n", "\\n", $value);
                $sqlOutput .= "'" . $value . "'";
            } else {
                $sqlOutput .= "NULL";
            }
            
            if ($i < ($fieldsCount - 1)) {
                $sqlOutput .= ",";
            }
        }
        $sqlOutput .= ")";
    }
    
    if ($hasRows) {
        $sqlOutput .= ";\n";
    }
    $sqlOutput .= "\n\n";
}

// 5. Append isolated structural parameters and constraints at the very bottom (exactly like phpMyAdmin)
if (!empty($alterStatements)) {
    $sqlOutput .= "-- --------------------------------------------------------\n";
    $sqlOutput .= "-- Indexes and Constraints for dumped tables\n";
    $sqlOutput .= "-- --------------------------------------------------------\n\n";
    foreach ($alterStatements as $alterCommand) {
        $sqlOutput .= $alterCommand . "\n";
    }
    $sqlOutput .= "\n";
}

$sqlOutput .= "COMMIT;\n";

// Clear system output buffers safely
ob_clean();

// 6. Build file headers to pass download sequence directly to browser
$fileName = $currentDb . "_backup_" . date('Y-m-d_H-i-s') . ".sql";

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Content-Length: ' . strlen($sqlOutput));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

// Stream generated backup data straight to storage destination
echo $sqlOutput;
exit;
?>