<?php
declare(strict_types=1);
$horizontal=in_array($anexo,['2','3'],true);
$titulo=['1'=>'Ficha de registro','2'=>'Control de prácticas preprofesionales',
    '3'=>'Ficha de seguimiento de prácticas preprofesionales','5'=>'Ficha de evaluación de la empresa'][$anexo];
$valor=static fn(string $campo):string=>e($datos[$campo]??'');
?>
<!doctype html><html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Anexo 0<?= $anexo ?> · <?= e($titulo) ?></title>
<style>
@page {size:A4 <?= $horizontal?'landscape':'portrait' ?>;margin:11mm}
body{color:#101624;font:<?= $horizontal?'10':'11' ?>pt Arial,sans-serif;margin:0 auto;max-width:<?= $horizontal?'274':'187' ?>mm}
nav{padding:16px;background:#edf3ff;line-height:1.6}
button{padding:10px 16px;background:#1748b2;color:white;border:0;border-radius:8px;cursor:pointer}
header{text-align:center;line-height:1.4;text-transform:uppercase;font-weight:bold;position:relative;font-size:9pt;margin-bottom:4mm}
img{position:absolute;left:3mm;top:0;width:15mm}
h1{font-size:12pt;margin:3mm 0}h2{font-size:11pt;margin-top:6mm}
table{border-collapse:collapse;width:100%;table-layout:fixed;margin:2mm 0}
th,td{padding:1.4mm;border:1px solid #333;overflow-wrap:anywhere}
tr,.firmas,header{break-inside:avoid}
.firmas{display:flex;justify-content:space-around;text-align:center;margin-top:17mm;font-size:9pt}
.firmas span{border-top:1px solid;width:38%;padding-top:2mm}
.control{font-size:8.5pt;text-align:center}
.control td{height:4.6mm;padding:.6mm}
small{display:block;font-size:8pt;line-height:1.45}
.datos th{text-align:left;width:25%}
@media print{nav{display:none}body{max-width:none}}
</style></head><body>
<nav><button onclick="window.print()">Imprimir o guardar como PDF</button> Formato SGPP basado en el reglamento de 2012. Completa los espacios y firmas correspondientes.</nav>
<header><img src="assets/undac.png" alt="UNDAC">Universidad Nacional Daniel Alcides Carrión<br>Facultad de Ingeniería<br>Ingeniería de Sistemas y Computación
<h1>Anexo 0<?= $anexo ?> · <?= e($titulo) ?></h1></header>
<?php if ($anexo==='1'): ?>
    <h2>1. Estudiante</h2>
    <table class="datos">
        <tr><th>N.º de registro</th><td><?= $valor('numero') ?></td></tr>
        <tr><th>Apellidos y nombres</th><td><?= e($p['alumno']) ?></td></tr>
        <tr><th>Código de matrícula</th><td><?= $valor('codigo') ?></td></tr>
        <tr><th>Semestre</th><td><?= e($p['semestre']) ?></td></tr>
        <tr><th>Fecha</th><td><?= $valor('fecha_registro') ?></td></tr>
    </table>
    <h2>2. Empresa o institución</h2>
    <table class="datos"><tr><th>Razón social</th><td><?= e($p['empresa']??'') ?></td></tr>
        <?php foreach (['direccion','telefono_cp','distrito','provincia','region'] as $k): ?>
            <tr><th><?= e(FICHA_DATOS[$k]) ?></th><td><?= $valor($k) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <h2>3. Características de la práctica</h2>
    <table class="datos">
        <tr><th>Inicio</th><td><?= fechaCorta($p['fecha_inicio']) ?></td></tr>
        <tr><th>Fin previsto</th><td><?= fechaCorta($p['fecha_fin']) ?></td></tr>
        <?php foreach (['horario','renovacion','hasta','gerencia','oficina','jefe_area','jefe_directo','pago'] as $k): ?>
            <tr><th><?= e(FICHA_DATOS[$k]) ?></th><td><?= $valor($k) ?></td></tr>
        <?php endforeach; ?>
    </table>
<?php elseif ($horizontal): ?>
    <table>
        <tr><th>Estudiante</th><td colspan="3"><?= e($p['alumno']) ?></td><th>Código</th><td><?= $valor('codigo') ?></td></tr>
        <tr><th>Docente guía</th><td colspan="3"><?= e($p['docente']??'') ?></td><th>Semestre</th><td><?= e($p['semestre']) ?></td></tr>
        <tr><th>Centro de prácticas</th><td colspan="3"><?= e($p['empresa']??'') ?></td><th>Mes y año</th><td><?= e($mes) ?></td></tr>
        <?php if ($anexo==='2'): ?>
            <tr><th>Domicilio</th><td colspan="3"><?= $valor('domicilio') ?></td><th>Teléfono</th><td><?= $valor('telefono') ?></td></tr>
            <tr><th>Dirección del centro</th><td colspan="3"><?= $valor('direccion') ?></td><th>Teléfono CP</th><td><?= $valor('telefono_cp') ?></td></tr>
        <?php endif; ?>
    </table>
    <?php if ($anexo==='2'):
        $primero=new DateTimeImmutable($mes.'-01');
        $semanas=[];
        $extras=[];
        $totalMin=0;
        $notas=[];
        for ($f=$primero; $f->format('Y-m')===$mes; $f=$f->modify('+1 day')) {
            $fecha=$f->format('Y-m-d');
            $registro=$dias[$fecha]??[];
            $ok=($registro['estado']??'')==='aprobada';
            $diaSemana=(int)$f->format('N');
            if ($ok) {
                $totalMin+=minutosDia($registro);
                if ($registro['incidencia']) $notas[]=$f->format('d/m').' · '.$registro['incidencia'].' · '.$registro['actividad'];
            }
            if ($diaSemana>5) {
                if ($ok) $extras[]=$registro;
                continue;
            }
            $semanas[$f->modify('monday this week')->format('Y-m-d')][$diaSemana]=$ok?$registro:[];
        }
    ?>
    <table class="control">
        <thead><tr><th colspan="2" rowspan="2">Semana</th>
        <?php foreach (['Lunes','Martes','Miércoles','Jueves','Viernes'] as $d): ?><th colspan="2"><?= $d ?></th><?php endforeach; ?></tr>
        <tr><?php for ($i=0;$i<5;$i++): ?><th>Hora</th><th>Firma</th><?php endfor; ?></tr></thead>
        <?php foreach ($semanas as $inicio=>$semana): ?>
            <tbody>
            <?php foreach (['entrada','salida'] as $tipo): ?>
                <tr><?php if ($tipo==='entrada'): ?><th rowspan="2"><?= date('d/m',strtotime($inicio)) ?><br>al <?= date('d/m',strtotime($inicio.' +4 days')) ?></th><?php endif; ?>
                <th><?= ucfirst($tipo) ?></th>
                <?php for ($d=1;$d<=5;$d++): ?>
                    <td><?= !isset($semana[$d])?'—':e($semana[$d]['incidencia']??substr($semana[$d][$tipo]??'',0,5)) ?></td><td></td>
                <?php endfor; ?></tr>
            <?php endforeach; ?>
            </tbody>
        <?php endforeach; ?>
    </table>
    <?php if ($extras): ?>
        <table><tr><th>Fin de semana</th><th>Entrada</th><th>Firma</th><th>Salida</th><th>Firma</th></tr>
        <?php foreach ($extras as $r): ?><tr><td><?= fechaCorta($r['fecha']) ?></td><td><?= e($r['incidencia']??substr($r['entrada'],0,5)) ?></td><td></td><td><?= e(substr($r['salida']??'',0,5)) ?></td><td></td></tr><?php endforeach; ?></table>
    <?php endif; ?>
    <p>Horas aprobadas del mes · <?= intdiv($totalMin,60) ?> h <?= $totalMin%60 ?> min</p>
    <p>Observaciones · <?= e(implode(' / ',$notas)) ?> ____________________________________</p>
    <small><?php foreach (INCIDENCIAS as $k=>$v): ?><?= e($k.' · '.$v) ?> &nbsp; <?php endforeach; ?></small>
    <?php else: ?>
        <table><tr><th style="width:7%">Visita</th><th style="width:13%">Fecha</th><th>Actividad desarrollada por el estudiante</th><th style="width:20%">Firma del estudiante</th></tr>
            <?php for ($n=0;$n<max(14,count($visitas));$n++): ?>
                <tr><td><?= $n+1 ?></td><td><?= isset($visitas[$n])?fechaCorta($visitas[$n]['fecha']):'' ?></td><td><?= e($visitas[$n]['actividad']??'') ?></td><td></td></tr>
            <?php endfor; ?>
        </table>
        <p>Observaciones · <?= e(implode(' / ',array_filter(array_column($visitas,'observacion')))) ?> ___________________________</p>
    <?php endif; ?>
    <div class="firmas"><span>Firma del docente guía</span><span>Firma y sello del <?= $anexo==='2'?'responsable del centro de prácticas':'supervisor de la comisión' ?></span></div>
<?php else: ?>
    <h2>I. Datos de la empresa o institución</h2>
    <table class="datos">
        <tr><th>Razón social</th><td><?= e($p['empresa']??'') ?></td></tr>
        <tr><th>Practicante</th><td><?= e($p['alumno']) ?></td></tr>
        <tr><th>Dependencia</th><td><?= $valor('oficina') ?></td></tr>
        <tr><th>Evaluador</th><td></td></tr><tr><th>Cargo</th><td></td></tr>
    </table>
    <h2>II. Evaluación a cargo de la empresa</h2>
    <table><tr><th>Criterio</th><th>Calificación de 0 a 20</th></tr>
    <?php foreach (['Iniciativa','Habilidad','Cooperación','Organización del trabajo','Eficiencia','Dedicación','Cumplimiento','Sociabilidad','Puntualidad','Asistencia'] as $criterio): ?>
        <tr><td><?= $criterio ?></td><td></td></tr>
    <?php endforeach; ?></table>
    <p>Excelente (18–20) · Muy bueno (16–17) · Bueno (13–15) · Regular (11–12) · Deficiente (08–10) · Ineficiente (00–07)</p>
<?php endif; ?>
</body></html>
