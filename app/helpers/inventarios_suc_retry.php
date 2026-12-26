<?php
/** Reintentos acotados de transacciones InnoDB; nunca reintenta un COMMIT ambiguo. */
function gydInvRetryable(Throwable $e): bool {
    if (!$e instanceof PDOException) return false;
    $driver=(int)($e->errorInfo[1]??0);
    return in_array($driver,[1213,1205],true) || ($driver===0 && (string)$e->getCode()==='40001');
}
function gydInvTx(PDO $db, callable $work, callable $recovered, bool $readCommitted=false, ?callable $sleep=null) {
    if ($db->inTransaction()) throw new LogicException('No se permiten transacciones anidadas.');
    $delays=[100000,250000,500000,1000000,2000000];
    $sleep=$sleep??static function(int $us):void {usleep($us+random_int(0,75000));};
    $codes=[];
    for ($attempt=0;;$attempt++) {
        if ($readCommitted && $db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false) throw new RuntimeException('No se pudo configurar la transacción.');
        if (!$db->beginTransaction()) throw new RuntimeException('No se pudo iniciar la transacción.');
        $committing=false;
        try {
            $result=$work();
            $committing=true;
            if (!$db->commit()) throw new RuntimeException('No se pudo confirmar la transacción.');
        } catch (Throwable $e) {
            // 1213 puede haber revertido todo en el servidor; 1205 normalmente no.
            if ($db->inTransaction() && !$db->rollBack()) throw new RuntimeException('No se pudo revertir la transacción.',0,$e);
            if ($committing || !gydInvRetryable($e) || $attempt>=count($delays)) throw $e;
            $codes[]=(int)($e->errorInfo[1]??1213);
            $sleep($delays[$attempt]);
            continue;
        }
        if ($codes) $recovered($codes);
        return $result;
    }
}
