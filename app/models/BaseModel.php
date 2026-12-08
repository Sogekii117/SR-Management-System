<?php

namespace App\Models;

use App\Core\Database;

/**
 * Lightweight data-access base for straightforward CRUD.
 * Complex, multi-table operations live in services with explicit transactions.
 */
abstract class BaseModel
{
    protected string $table = '';
    protected string $primaryKey = 'id';
    /** @var string[] Columns accepted from forms. */
    protected array $fillable = [];

    public function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT * FROM {$this->table} WHERE {$this->primaryKey} = ? LIMIT 1"
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function all(string $orderBy = 'id DESC'): array
    {
        return Database::connection()
            ->query("SELECT * FROM {$this->table} ORDER BY {$orderBy}")
            ->fetchAll();
    }

    public function create(array $data): int
    {
        $data = $this->filter($data);
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $sql = "INSERT INTO {$this->table} (" . implode(', ', $columns) . ") VALUES ({$placeholders})";
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute(array_values($data));
        return (int) Database::connection()->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $data = $this->filter($data);
        if (empty($data)) {
            return;
        }
        $assignments = implode(', ', array_map(fn ($c) => "{$c} = ?", array_keys($data)));
        $stmt = Database::connection()->prepare(
            "UPDATE {$this->table} SET {$assignments} WHERE {$this->primaryKey} = ?"
        );
        $stmt->execute([...array_values($data), $id]);
    }

    public function delete(int $id): void
    {
        $stmt = Database::connection()->prepare(
            "DELETE FROM {$this->table} WHERE {$this->primaryKey} = ?"
        );
        $stmt->execute([$id]);
    }

    protected function filter(array $data): array
    {
        return array_intersect_key($data, array_flip($this->fillable));
    }
}
