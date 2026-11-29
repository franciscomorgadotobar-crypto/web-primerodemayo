<?php
require __DIR__ . '/_base.php';
$u=requiere_login();
header('Cache-Control: private, no-store');
if (!puede_ver_visitas()) { http_response_code(403); exit('Acceso no autorizado.'); }
$dias=(int)($_GET['dias'] ?? 30);
if (!in_array($dias,[7,14,30,90,180,365],true)) $dias=30;
$hoy=new DateTimeImmutable('today');
$inicio=$hoy->modify('-'.($dias-1).' days');
$prev=$inicio->modify('-'.$dias.' days');
$fin=$hoy->format('Y-m-d'); $ini=$inicio->format('Y-m-d');
$st=db()->prepare("SELECT fecha,ruta,origen,evento,cantidad FROM web_visitas_diarias WHERE fecha BETWEEN ? AND ? ORDER BY fecha");
$st->execute([$prev->format('Y-m-d'),$fin]);
$series=[]; $origenes=[]; $rutas=[]; $clicks=[]; $tot=['vistas'=>0,'instagram'=>0,'enlaces'=>0,'agendar'=>0]; $ant=$tot;
for($i=0;$i<$dias;$i++) $series[$inicio->modify("+$i days")->format('Y-m-d')]=0;
foreach($st as $r){
    $n=(int)$r['cantidad']; $actual=$r['fecha'] >= $ini;
    if($r['evento']==='vista'){
        if($actual){
            $tot['vistas']+=$n;
            if($r['origen']==='Instagram')$tot['instagram']+=$n;
            if($r['ruta']==='/enlaces')$tot['enlaces']+=$n;
            if(str_starts_with($r['ruta'],'/agendar'))$tot['agendar']+=$n;
            $series[$r['fecha']]+=$n;
            $origenes[$r['origen']]=($origenes[$r['origen']]??0)+$n;
            $rutas[$r['ruta']]=($rutas[$r['ruta']]??0)+$n;
        }else{
            $ant['vistas']+=$n;
            if($r['origen']==='Instagram')$ant['instagram']+=$n;
            if($r['ruta']==='/enlaces')$ant['enlaces']+=$n;
            if(str_starts_with($r['ruta'],'/agendar'))$ant['agendar']+=$n;
        }
    }elseif($actual){$clicks[$r['evento']]=($clicks[$r['evento']]??0)+$n;}
}
arsort($origenes); arsort($rutas); arsort($clicks);
$max=max(1,...array_values($series));
$labels=['vistas'=>'Páginas vistas','instagram'=>'Vistas desde Instagram','enlaces'=>'Vistas de /enlaces/','agendar'=>'Vistas de solicitudes'];
$clickLabels=['solicitar'=>'Solicitar un espacio','navegar'=>'Ir a contenido del sitio','instagram'=>'Instagram','mapa'=>'Cómo llegar','correo'=>'Correo'];
$primera=db()->query("SELECT MIN(fecha) FROM web_visitas_diarias")->fetchColumn();
cabecera('Estadísticas web','visitas');
?>
<style>
.vis-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:18px}
.vis-kpi strong{display:block;font-size:32px;margin:8px 0;color:var(--ink)}
.vis-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:16px;margin:16px 0}
.vis-bar{height:7px;background:#ececec;border-radius:5px;overflow:hidden;margin:5px 0 12px}
.vis-bar span{display:block;height:100%;background:#d71920}
.vis-line{display:flex;justify-content:space-between;gap:10px;overflow-wrap:anywhere;font-size:14px}
.vis-line b{flex-shrink:0}
.vis-graph{display:flex;align-items:end;gap:2px;height:145px;border-bottom:1px solid #ddd}
.vis-graph span{background:#d71920;flex:1;min-width:0}
.vis-filter{display:flex;align-items:end;gap:8px;flex-wrap:wrap}
</style>
<div class="pageHeading"><div><div class="eyebrow">Analítica · acceso privado</div><h1>Estadísticas web</h1><p class="muted">Tráfico del sitio y enlaces de Instagram.</p></div>
<form class="vis-filter" method="get"><label>Días a analizar <select name="dias" class="field"><?php foreach([7,14,30,90,180,365] as $n): ?><option value="<?= $n ?>" <?= $dias===$n?'selected':'' ?>><?= $n ?> días</option><?php endforeach; ?></select></label><button class="btn btnred">Actualizar</button></form></div>
<p class="muted"><?= h($inicio->format('d/m/Y')) ?> – <?= h($hoy->format('d/m/Y')) ?> · <?= $primera ? 'Medición desde '.h((string)$primera) : 'Aún no hay registros. Los datos aparecerán al recibir las primeras visitas.' ?></p>
<div class="vis-kpis"><?php foreach($labels as $k=>$label): ?><div class="panel vis-kpi"><?= h($label) ?><strong><?= number_format($tot[$k],0,',','.') ?></strong><small class="muted"><?php if($primera && $primera <= $prev->format('Y-m-d') && $ant[$k]>0): ?><?= sprintf('%+.1f',100*($tot[$k]-$ant[$k])/$ant[$k]) ?>% vs. periodo anterior<?php else: ?>Sin comparación completa<?php endif; ?></small></div><?php endforeach; ?></div>
<div class="panel"><h2>Evolución diaria</h2><p class="muted">Páginas vistas por día · máximo <?= $max===1 && !$tot['vistas']?0:$max ?></p><div class="vis-graph" role="img" aria-label="Gráfico de páginas vistas diarias"><?php foreach($series as $d=>$n): ?><span title="<?= h($d) ?>: <?= $n ?>" style="height:<?= round($n*100/$max,2) ?>%"></span><?php endforeach; ?></div><div class="vis-line"><small><?= h($ini) ?></small><small><?= h($fin) ?></small></div><details><summary>Ver datos diarios</summary><?php foreach(array_reverse($series,true) as $d=>$n): ?><div class="vis-line"><span><?= h($d) ?></span><b><?= $n ?></b></div><?php endforeach; ?></details></div>
<div class="vis-grid"><section class="panel"><h2>Origen del tráfico</h2><?php if(!$origenes): ?><p class="muted">Sin datos en este periodo.</p><?php endif; ?><?php foreach($origenes as $k=>$n): ?><div class="vis-line"><span><?= h($k) ?></span><b><?= $n ?> (<?= round($n*100/max(1,$tot['vistas'])) ?>%)</b></div><div class="vis-bar"><span style="width:<?= round($n*100/max(1,$tot['vistas']),2) ?>%"></span></div><?php endforeach; ?></section>
<section class="panel"><h2>Páginas más visitadas</h2><?php if(!$rutas): ?><p class="muted">Sin datos en este periodo.</p><?php endif; ?><?php foreach(array_slice($rutas,0,15,true) as $k=>$n): ?><div class="vis-line"><span><?= h($k) ?></span><b><?= $n ?></b></div><div class="vis-bar"><span style="width:<?= round($n*100/max(1,$tot['vistas']),2) ?>%"></span></div><?php endforeach; ?></section>
<section class="panel"><h2>Clics en /enlaces/</h2><?php if(!$clicks): ?><p class="muted">Sin datos en este periodo.</p><?php endif; ?><?php foreach($clicks as $k=>$n): ?><div class="vis-line"><span><?= h($clickLabels[$k]??$k) ?></span><b><?= $n ?></b></div><div class="vis-bar"><span style="width:<?= round($n*100/max(1,array_sum($clicks)),2) ?>%"></span></div><?php endforeach; ?></section></div>
<p class="muted">Fuente: medición propia del sitio. Las cifras son páginas vistas, no personas únicas. Los clics no equivalen a solicitudes enviadas. No se guardan IP, identificadores personales ni parámetros completos de seguimiento; los bloqueadores y preferencias de privacidad pueden reducir el conteo.</p>
<?php pie();
