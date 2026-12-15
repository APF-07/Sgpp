<!doctype html>
<html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Carta de presentación SGPP-<?= (int)$t['solicitud_id'] ?></title>
<style>
body{background:#edf3fb;color:#152640;font:16px/1.75 Georgia,serif;margin:0}
main{max-width:680px;margin:2rem auto;padding:6%;background:white;overflow-wrap:anywhere}
header,footer{text-align:center}header{border-bottom:2px solid #183c76;color:#12356e;font:bold 20px/1.5 system-ui}
img{display:block;margin:auto}h1{font-size:20px;margin:2rem 0}time{display:block;text-align:right}
footer{margin:6rem auto 0;width:65%;border-top:1px solid}
button{background:#174ab1;color:white;border:0;padding:14px 20px;border-radius:10px;display:block;margin:2rem auto;cursor:pointer}
@media print{button{display:none}body{background:white}main{margin:0;padding:0}}
</style>
<button onclick="window.print()">Imprimir o guardar como PDF</button>
<main>
<header><img src="assets/undac.png" width="72" alt="UNDAC">Universidad Nacional Daniel Alcides Carrión
<p>Ingeniería de Sistemas y Computación</p></header>
<time><?= date('d/m/Y',strtotime($t['emitida_en'])) ?></time>
<h1>Carta de presentación N.º SGPP-<?= (int)$t['solicitud_id'] ?></h1>
<p>Señores<br><strong><?= e($t['empresa']) ?></strong></p>
<p>De mi consideración,</p>
<p>Me es grato presentar a <strong><?= e($t['nombre_alumno']) ?></strong>, estudiante de Ingeniería de Sistemas y Computación de nuestra universidad, y solicitar que se considere su incorporación a su organización para realizar prácticas preprofesionales.</p>
<p>De aceptar la solicitud, agradeceremos que comuniquen por escrito su conformidad y la fecha de inicio de las prácticas.</p>
<p>Atentamente,</p>
<footer><?= e($t['nombre_director']) ?><br>Dirección · UNDAC</footer>
</main></html>
