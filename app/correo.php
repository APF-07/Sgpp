<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function correoInstitucional(string $direccion): bool
{
    return strlen($direccion)<=254 && filter_var($direccion,FILTER_VALIDATE_EMAIL)
        && str_ends_with(strtolower($direccion),'@undac.edu.pe');
}

function configurarRemitente(): ?array
{
    // XAMPP: la carpeta sgpp-privado queda al mismo nivel que htdocs.
    $ruta=dirname(__DIR__,3).'/sgpp-privado/gmail.json';
    $config=is_readable($ruta) ? json_decode((string)@file_get_contents($ruta),true) : [];
    $usuario=getenv('SGPP_SMTP_USER') ?: ($config['usuario']??'');
    $clave=getenv('SGPP_SMTP_PASSWORD') ?: ($config['clave']??'');
    if (!is_string($usuario) || !is_string($clave) || !correoInstitucional($usuario) || $clave==='') return null;
    return ['usuario'=>$usuario,'clave'=>$clave];
}

function clienteGmail(array $config): PHPMailer
{
    require_once __DIR__.'/PHPMailer/Exception.php';
    require_once __DIR__.'/PHPMailer/SMTP.php';
    require_once __DIR__.'/PHPMailer/PHPMailer.php';
    $mail=new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host='smtp.gmail.com';
    $mail->Port=587;
    $mail->SMTPSecure=PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPAuth=true;
    $mail->Username=$config['usuario'];
    $mail->Password=$config['clave'];
    $mail->Timeout=10;
    $mail->SMTPOptions=['ssl'=>[
        'verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false,
        'cafile'=>__DIR__.'/cacert.pem'
    ]];
    $mail->CharSet='UTF-8';
    $mail->Encoding='base64';
    $mail->setFrom($config['usuario'],'SGPP · UNDAC');
    return $mail;
}

function prepararCorreo(PHPMailer $mail, array $aviso): void
{
    $mail->clearAllRecipients();
    $mail->addAddress($aviso['correo']);
    $mail->Subject='[SGPP] '.$aviso['asunto'];
    $mail->MessageID='<sgpp-'.hash('sha256',$aviso['notificacion_id'].'|'.$aviso['correo'].'|'.$aviso['enviada_en']).'@undac.edu.pe>';
    $mail->isHTML(true);
    $esc=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $base=rtrim((string)getenv('SGPP_BASE_URL'),'/');
    $link='';
    // Un enlace a localhost abriría la computadora de quien recibe el correo.
    if (filter_var($base,FILTER_VALIDATE_URL) && parse_url($base,PHP_URL_SCHEME)==='https'
        && !in_array(strtolower((string)parse_url($base,PHP_URL_HOST)),['localhost','127.0.0.1','[::1]'],true)
        && !isset(parse_url($base)['user']) && !strpbrk($base,'?#')) {
        $link=$base.'/'.substr(enlaceAviso($aviso['destino']??null),2);
    }
    $instruccion='Ingresa a SGPP y abre la campana de notificaciones para consultar los detalles.';
    $mail->AltBody="SGPP · UNDAC\n\n".$aviso['asunto']."\n".$aviso['mensaje']."\n\n".$instruccion
        .($link?"\n".$link:'')."\n\nUniversidad Nacional Daniel Alcides Carrión";
    $mail->Body='<html lang="es"><body style="margin:0;padding:24px;background:#eff4fc;font:16px/1.6 Arial,sans-serif;color:#102140">'
        .'<div style="max-width:560px;margin:auto;background:white;border-radius:16px">'
        .'<div style="background:#103775;color:white;padding:18px 26px;font-weight:bold;border-radius:16px 16px 0 0">SGPP &nbsp; · &nbsp; UNDAC</div>'
        .'<div style="padding:24px 26px"><h1 style="font-size:21px;margin:0">'.$esc($aviso['asunto']).'</h1>'
        .'<p>'.$esc($aviso['mensaje']).'</p><p style="color:#445979">'.$instruccion.'</p>'
        .($link?'<p><a style="display:inline-block;text-decoration:none;background:#174abd;padding:10px 18px;color:white;border-radius:9px" href="'.$esc($link).'">Ver en SGPP</a></p>':'')
        .'<small style="color:#526684">Universidad Nacional Daniel Alcides Carrión</small></div></div></body></html>';
}

function colaInstalada(PDO $db): bool
{
    return (bool)$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name='correos_notificacion'")->fetchColumn();
}

// Las filas en envío quedan reservadas durante diez minutos si se interrumpe PHP.
const CORREO_LISTO = "estado IN ('pendiente','enviando') AND disponible_en<=UTC_TIMESTAMP()";

function correoPendiente(PDO $db): bool
{
    return configurarRemitente()!==null && colaInstalada($db)
        && (bool)$db->query('SELECT 1 FROM correos_notificacion WHERE '.CORREO_LISTO.' LIMIT 1')->fetchColumn();
}

function procesarCorreos(PDO $db,int $limite=4): int
{
    $config=configurarRemitente();
    if (!$config || !colaInstalada($db)) return 0;
    // Compartido entre Apache y la tarea de Windows. No mantener transacciones durante SMTP.
    if (!(int)$db->query("SELECT GET_LOCK('sgpp.correos_notificacion',0)")->fetchColumn()) return 0;
    $enviados=0;
    $mail=null;
    try {
        $destino=esquemaAvisos($db)===2?'n.destino':'NULL AS destino';
        $mail=clienteGmail($config);
        $mail->SMTPKeepAlive=true;
        $consulta=$db->prepare("SELECT c.notificacion_id,c.correo,c.intentos,n.asunto,n.mensaje,n.enviada_en,
            $destino,u.correo AS actual,u.activo
            FROM correos_notificacion c JOIN notificaciones n ON n.id=c.notificacion_id
            JOIN usuarios u ON u.id=n.destinatario_id
            WHERE c.".CORREO_LISTO." ORDER BY c.disponible_en,c.notificacion_id LIMIT 1");
        for ($i=0;$i<$limite;$i++) {
            $consulta->execute();
            $fila=$consulta->fetch();
            if (!$fila) break;
            $id=$fila['notificacion_id'];
            if (!$fila['activo'] || !correoInstitucional($fila['correo']) ||
                strtolower(trim($fila['actual']))!==$fila['correo']) {
                consultaFlujo($db,"UPDATE correos_notificacion SET estado='omitido',detalle='Cuenta inactiva o correo no vigente' WHERE notificacion_id=?",[$id]);
                continue;
            }
            $intento=1+(int)$fila['intentos'];
            consultaFlujo($db,"UPDATE correos_notificacion SET estado='enviando',intentos=?,disponible_en=UTC_TIMESTAMP()+INTERVAL 10 MINUTE
                WHERE notificacion_id=?",[$intento,$id]);
            try {
                prepararCorreo($mail,$fila);
                if (!$mail->send()) throw new RuntimeException('SMTP');
            } catch (Throwable $ex) {
                $minutos=[1=>1,2=>5,3=>15,4=>60][$intento]??60;
                $estado=$intento>=5?'fallido':'pendiente';
                consultaFlujo($db,"UPDATE correos_notificacion SET estado=?,detalle='SMTP no confirmó el envío',
                    disponible_en=UTC_TIMESTAMP()+INTERVAL $minutos MINUTE WHERE notificacion_id=?",[$estado,$id]);
                error_log('SGPP correo: envío no confirmado, notificación '.(int)$id);
                break;
            }
            consultaFlujo($db,"UPDATE correos_notificacion SET estado='enviado',enviado_en=UTC_TIMESTAMP(),detalle=NULL
                WHERE notificacion_id=?",[$id]);
            $enviados++;
        }
    } finally {
        $mail?->smtpClose();
        $db->query("SELECT RELEASE_LOCK('sgpp.correos_notificacion')");
    }
    return $enviados;
}
