<?php
namespace Core;
class Database {
    private static ?\PDO $db = null;
    public static function connection(): \PDO {
        if (self::$db===null) {
            self::$db=new \PDO('mysql:host='.env('DB_HOST','127.0.0.1').';port='.env('DB_PORT','3306').';dbname='.env('DB_NAME','uit_fixed_php').';charset=utf8mb4', env('DB_USER','root'), env('DB_PASSWORD'), [\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC, \PDO::ATTR_EMULATE_PREPARES=>false]);
            self::$db->exec("SET time_zone = '+07:00'");
        }
        return self::$db;
    }
    public static function query(string $sql, array $args=[]): \PDOStatement { $s=self::connection()->prepare($sql); $s->execute($args); return $s; }
    public static function one(string $sql, array $args=[]): ?array { return self::query($sql,$args)->fetch() ?: null; }
    public static function all(string $sql, array $args=[]): array { return self::query($sql,$args)->fetchAll(); }
    public static function insert(string $table, array $data): int {
        self::query('INSERT INTO `'.$table.'` (`'.implode('`,`',array_keys($data)).'`) VALUES ('.implode(',',array_fill(0,count($data),'?')).')',array_values($data));
        return (int) self::connection()->lastInsertId();
    }
    public static function transaction(callable $fn): mixed {
        $db=self::connection(); $db->beginTransaction();
        try { $result=$fn(); $db->commit(); return $result; } catch (\Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
}
