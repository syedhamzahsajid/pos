<?php
// Database connection setup
require 'connection.php';

// Fetch the list of tables in the database
$tablesSql = "SHOW TABLES";
$tablesResult = $conn->query($tablesSql);

// Initialize SQL dump
$sqlDump = '';

// Loop through the tables and generate SQL statements
while ($table = $tablesResult->fetch_row()) {
    $tableName = $table[0];

    // Get the data for the table
    $selectDataSql = "SELECT * FROM $tableName";
    $selectDataResult = $conn->query($selectDataSql);

    // Loop through the rows and generate INSERT statements
    while ($row = $selectDataResult->fetch_assoc()) {
        $columns = implode(', ', array_map('wrapWithBackticks', array_keys($row)));
        $values = implode(', ', array_map('wrapWithQuotes', array_values($row)));

        // Append the INSERT statement to the SQL dump
        $sqlDump .= "INSERT INTO $tableName ($columns) VALUES ($values);\n";
    }
}

// Close the database connection
$conn->close();

// Set the content type to plain text
header('Content-Type: application/sql');

// Output the SQL dump
echo $sqlDump;

// Function to wrap a string with backticks
function wrapWithBackticks($value) {
    return "`$value`";
}

// Function to wrap a string with single quotes
function wrapWithQuotes($value) {
    return "'$value'";
}
?>
