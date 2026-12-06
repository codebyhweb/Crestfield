<?php
// core/Database.php
// Absolute path: this file is reached from many working directories
// (the dev router chdir()s into the script folder), so a relative require
// silently loads the wrong config or none at all.
require_once __DIR__ . '/config.php';

class Database {
    private $host = DB_HOST;
    private $user = DB_USER;
    private $pass = DB_PASS;
    private $dbname = DB_NAME;

    private $dbh;
    private $stmt;
    private $error;

    public function __construct() {
        // Set DSN
        $dsn = 'mysql:host=' . $this->host . ';dbname=' . $this->dbname;
        $options = array(
            PDO::ATTR_PERSISTENT => true,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        );

        // Create PDO instance
        try {
            $this->dbh = new PDO($dsn, $this->user, $this->pass, $options);
        } catch (PDOException $e) {
            $this->error = $e->getMessage();
            echo "Database Connection Error: " . $this->error;
            die();
        }
    }

    // Prepare statement with query
    public function query($sql) {
        $this->stmt = $this->dbh->prepare($sql);
    }

    // Bind values
    public function bind($param, $value, $type = null) {
        if (is_null($type)) {
            switch (true) {
                case is_int($value):
                    $type = PDO::PARAM_INT;
                    break;
                case is_bool($value):
                    $type = PDO::PARAM_BOOL;
                    break;
                case is_null($value):
                    $type = PDO::PARAM_NULL;
                    break;
                default:
                    $type = PDO::PARAM_STR;
            }
        }
        $this->stmt->bindValue($param, $value, $type);
    }

    // Execute the prepared statement
    public function execute() {
        return $this->stmt->execute();
    }

    // Get result set as array of objects
    public function resultSet() {
        $this->execute();
        return $this->stmt->fetchAll(PDO::FETCH_OBJ);
    }

    // Get single record as object
    public function single() {
        $this->execute();
        return $this->stmt->fetch(PDO::FETCH_OBJ);
    }

    // Get row count
    public function rowCount() {
        return $this->stmt->rowCount();
    }

    /**
     * The underlying PDO handle.
     *
     * Needed for bulk seeding, where preparing one statement and executing it
     * many times is far cheaper than re-preparing through query()/bind().
     */
    public function pdo(): PDO {
        return $this->dbh;
    }

    // Transaction methods
    public function beginTransaction() {
        return $this->dbh->beginTransaction();
    }

    public function commit() {
        return $this->dbh->commit();
    }

    public function rollBack() {
        return $this->dbh->rollBack();
    }

    public function inTransaction() {
        return $this->dbh->inTransaction();
    }

    public function lastInsertId() {
        return $this->dbh->lastInsertId();
    }

    /**
     * Returns an array of column names for the given table.
     * Cached per table for the lifetime of the request.
     */
    public function columns(string $table): array {
        static $cache = [];
        if (isset($cache[$table])) { return $cache[$table]; }
        $cols = [];
        try {
            $stmt = $this->dbh->query("SHOW COLUMNS FROM `" . str_replace('`', '', $table) . "`");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cols[] = $row['Field'];
            }
        } catch (PDOException $e) {
            // Table missing or unreadable — report no columns rather than crashing.
            $cols = [];
        }
        $cache[$table] = $cols;
        return $cols;
    }

    /**
     * Checks whether a table has a given column.
     */
    public function hasColumn(string $table, string $column): bool {
        return in_array($column, $this->columns($table), true);
    }

    /**
     * Helper for IN queries: returns ?,?,?
     */
    public function in_placeholder($array) {
        return implode(',', array_fill(0, count($array), '?'));
    }

    /**
     * Helper for IN queries: binds multiple values (1-indexed)
     */
    public function bind_in($array) {
        foreach($array as $i => $value) {
            $this->bind($i + 1, $value);
        }
    }
}
?>
