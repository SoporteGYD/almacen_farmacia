<?php
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/utils.php';
require_once __DIR__ . '/../app/controllers/InventariosAreaController.php';
requireLogin();
if (!puedeAccederAreaInventarios()) { http_response_code(403); exit('Acceso exclusivo de Inventarios.'); }
function numeroFiltro(string $nombre, int $min, int $max): int {
    $valor = filter_input(INPUT_GET, $nombre, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min,'max_range'=>$max]]);
    return $valor === false || $valor === null ? 0 : $valor;
}
$rack = numeroFiltro('rack',1,9);
$nivel = numeroFiltro('nivel',1,3);
$zona = numeroFiltro('zona',1,22);
$conteo = numeroFiltro('conteo',1,3) ?: 1;
$stock = $_GET['stock'] ?? 'todos';
if (!in_array($stock,['todos','positivo','sin_stock'],true)) $stock='todos';
$zonasMax = [1=>22,2=>20,3=>20,4=>16,5=>15,6=>22,7=>1,8=>1,9=>1];
$zonaMin = ($nivel===3 && in_array($rack,[4,5],true)) ? 10 : 1;
$valido = $rack && $nivel && ($rack<7 || $nivel===1) && (!$zona || ($zona >= $zonaMin && $zona <= $zonasMax[$rack]));
$error = '';
$productos = [];
if (isset($_GET['generar'])) {
    if (!$valido || (isset($_GET['zona']) && $_GET['zona'] !== '' && !$zona)) $error='Selecciona una ubicación válida.';
    else {
        try { $productos=(new InventariosAreaController())->productos($rack,$nivel,$zona,$stock); }
        catch (Throwable $ex) { error_log($ex->getMessage()); $error='No se pudo consultar la existencia. Intenta nuevamente.'; }
    }
}
$paginas = array_chunk($productos,25);
$etiquetas=[1=>'1ER CONTEO',2=>'2DO CONTEO',3=>'3ER CONTEO'];
$hoy = new DateTimeImmutable('now',new DateTimeZone('America/Merida'));
$dias=['DOMINGO','LUNES','MARTES','MIÉRCOLES','JUEVES','VIERNES','SÁBADO'];
$meses=[1=>'ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
$fecha=$dias[(int)$hoy->format('w')].' '.$hoy->format('d').'-'.$meses[(int)$hoy->format('n')].'-'.$hoy->format('y');
$moduleCss='inventarios_area';
include __DIR__ . '/../app/views/layouts/header.php';
?>
<div class="ia-screen">
  <section class="ia-panel ia-no-print">
    <small>ÁREA DE INVENTARIOS · CIUDAD HIDALGO</small>
    <h2>Inventario físico</h2><p>Genera la hoja de conteo por ubicación. La existencia física se deja en blanco.</p>
    <form method="get" class="ia-filters">
      <label>Rack<select name="rack" id="iaRack" required><option value="">Seleccionar</option><?php for($i=1;$i<=9;$i++): ?><option value="<?= $i ?>" <?= $rack===$i?'selected':'' ?>>Rack <?= $i ?></option><?php endfor; ?></select></label>
      <label>Nivel<select name="nivel" id="iaNivel" required><option value="">Seleccionar</option><?php for($i=1;$i<=3;$i++): ?><option value="<?= $i ?>" <?= $nivel===$i?'selected':'' ?>>Nivel <?= $i ?></option><?php endfor; ?></select></label>
      <label>Zona (opcional)<select name="zona" id="iaZona"><option value="">Todas</option><?php for($i=1;$i<=22;$i++): ?><option value="<?= $i ?>" <?= $zona===$i?'selected':'' ?>><?= sprintf('%02d',$i) ?></option><?php endfor; ?></select></label>
      <label>Verificación<select name="conteo"><?php foreach($etiquetas as $i=>$texto): ?><option value="<?= $i ?>" <?= $conteo===$i?'selected':'' ?>><?= e($texto) ?></option><?php endforeach; ?></select></label>
      <label>Productos<select name="stock"><option value="todos" <?= $stock==='todos'?'selected':'' ?>>Todos los productos</option><option value="positivo" <?= $stock==='positivo'?'selected':'' ?>>Con existencia positiva</option><option value="sin_stock" <?= $stock==='sin_stock'?'selected':'' ?>>Sin existencia (≤ 0)</option></select></label>
      <div class="ia-actions"><button name="generar" value="1">Generar hoja</button><?php if ($paginas): ?><button type="button" id="iaPrint" onclick="window.print()">Imprimir A4</button><?php endif; ?></div>
    </form>
    <?php if($error): ?><p role="alert" class="ia-error"><?= e($error) ?></p><?php elseif(isset($_GET['generar'])): ?><p><?= count($productos) ?> registros · <?= count($paginas) ?> hojas · 25 renglones por hoja. <?= !$paginas?'No hay productos para esta selección.':'' ?></p><?php endif; ?>
  </section>
  <div class="ia-preview">
  <?php foreach($paginas as $pagina=>$filas): ?>
    <section class="ia-sheet">
      <header class="ia-heading"><img src="assets/img/principal2.png" alt="G&D"><div><h2>DISTRIBUCIÓN G&amp;D S.A. DE C.V.</h2><h3>BODEGA - CD. HIDALGO</h3><div>ÁREA: <b>INVENTARIOS</b> &nbsp; VERIFICACIÓN: <b><?= e($etiquetas[$conteo]) ?></b></div><div>FORMATO: <b>RACK: <?= $rack ?> NIVEL: <?= $nivel ?> ZONA: <?= $zona?sprintf('%02d',$zona):'TODAS' ?></b></div><div>FECHA: <b><?= e($fecha) ?></b></div></div></header>
      <table class="ia-table"><colgroup><col style="width:15%"><col style="width:39%"><col style="width:7%"><col style="width:7%"><col style="width:7%"><col style="width:13%"><col style="width:12%"></colgroup><thead><tr><th>CÓDIGO</th><th>DESCRIPCIÓN</th><th>RACK</th><th>NIVEL</th><th>ZONA</th><th>EXISTENCIA SISTEMA</th><th>EXISTENCIA FÍSICA</th></tr></thead><tbody>
      <?php for($i=0;$i<25;$i++): $f=$filas[$i]??null; ?><tr><td><?= e($f['codigo']??'') ?></td><td><?= e($f['descripcion']??'') ?></td><td><?= $f?$f['rack']:'' ?></td><td><?= $f?$f['nivel']:'' ?></td><td><?= $f?sprintf('%02d',$f['zona']):'' ?></td><td><?= $f?number_format($f['existencia']):'' ?></td><td></td></tr><?php endfor; ?>
      </tbody></table>
      <div class="ia-signatures" aria-label="Firmas de verificación">
        <div class="ia-signature"><div class="ia-signature-line">C. Leonel Martinez Zamorano</div><strong>JEFE DE BODEGA</strong></div>
        <div class="ia-signature"><div class="ia-signature-line">Lic. Daniel Gamboa Guzmán</div><strong>JEFE DE INVENTARIOS</strong></div>
        <div class="ia-signature"><div class="ia-signature-line">C. Karyme Monserrat Pérez Farfán</div><strong>AUXILIAR DE BODEGA</strong></div>
        <div class="ia-signature"><div class="ia-signature-line">Ing. Diego Armando Martínez Pérez</div><strong>AUXILIAR DE INVENTARIOS</strong></div>
      </div>
      <footer class="ia-page-number">Hoja <?= $pagina+1 ?> de <?= count($paginas) ?></footer>
    </section>
  <?php endforeach; ?>
  </div>
</div>
<script>
(()=>{const r=document.getElementById('iaRack'),n=document.getElementById('iaNivel'),z=document.getElementById('iaZona'),max=[0,22,20,20,16,15,22,1,1,1];function actualizar(){const rack=+r.value;for(const o of n.options) o.disabled=+o.value>1&&rack>=7;if(n.selectedOptions[0]?.disabled)n.value='1';const min=+n.value===3&&(rack===4||rack===5)?10:1;for(const o of z.options)o.disabled=!!o.value&&(+o.value<min||+o.value>(max[rack]||22));if(z.selectedOptions[0]?.disabled)z.value='';}r.addEventListener('change',actualizar);n.addEventListener('change',actualizar);actualizar();document.querySelector('.ia-filters').addEventListener('change',()=>{const p=document.getElementById('iaPrint');if(p){p.disabled=true;p.textContent='Genera la hoja nuevamente';}});})();
</script>
<?php include __DIR__ . '/../app/views/layouts/footer.php'; ?>
