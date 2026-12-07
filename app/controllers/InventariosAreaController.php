<?php
require_once __DIR__ . '/../config/database.php';

class InventariosAreaController
{
    private PDO $conn;
    public function __construct(?PDO $conn = null) {
        $this->conn = $conn ?? (new Database())->connect();
    }

    public function productos(int $rack, int $nivel, int $zona, string $stock): array
    {
        // Una fila por producto y zona; jamás repetir el total global del producto.
        $sql = "SELECT p.id, p.codigo, p.descripcion, pe.ubicacion,
                       SUM(COALESCE(pe.existencia, 0)) AS existencia
                FROM producto_existencias pe
                INNER JOIN productos p ON p.id = pe.producto_id
                WHERE p.estado = 1
                  AND UPPER(TRIM(COALESCE(pe.sucursal, ''))) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO', 'CD HIDALGO')
                  AND UPPER(TRIM(pe.ubicacion)) LIKE :prefijo
                GROUP BY p.id, p.codigo, p.descripcion, pe.ubicacion";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':prefijo' => "R{$rack}N{$nivel}Z%"]);
        return self::ordenar($stmt->fetchAll(PDO::FETCH_ASSOC), $rack, $nivel, $zona, $stock);
    }

    public static function ordenar(array $filas, int $rack, int $nivel, int $zona, string $stock): array
    {
        $resultado = [];
        foreach ($filas as $fila) {
            if (!preg_match('/^R(\d+)N(\d+)Z(\d+)(?:\s*-\s*.+)?$/i', trim($fila['ubicacion']), $m)) continue;
            if ((int)$m[1] !== $rack || (int)$m[2] !== $nivel || ($zona && (int)$m[3] !== $zona)) continue;
            $z = (int)$m[3];
            $key = $fila['id'] . ':' . $z;
            if (!isset($resultado[$key])) {
                $resultado[$key] = array_merge($fila, ['rack'=>$rack, 'nivel'=>$nivel, 'zona'=>$z, 'existencia'=>0]);
            }
            $resultado[$key]['existencia'] += (int)$fila['existencia'];
        }
        $resultado = array_values(array_filter($resultado, static function($f) use ($stock) {
            return $stock === 'todos' || ($stock === 'positivo' && $f['existencia'] > 0) || ($stock === 'sin_stock' && $f['existencia'] <= 0);
        }));
        usort($resultado, static function($a,$b) {
            return ($a['zona'] <=> $b['zona']) ?: strnatcasecmp($a['codigo'], $b['codigo']) ?: ($a['id'] <=> $b['id']);
        });
        return $resultado;
    }
}
