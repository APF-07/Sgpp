<?php
declare(strict_types=1);

// 0: sin tabla, 1: esquema original, 2: enlaces de notificaciones.sql.
function esquemaAvisos(PDO $db): int
{
    static $version = null;
    if ($version===null) {
        $version=(int)$db->query("SELECT COUNT(*) FROM information_schema.columns
            WHERE table_schema=DATABASE() AND table_name='notificaciones'
            AND column_name IN ('destinatario_id','destino')")->fetchColumn();
    }
    return $version;
}

// Se ejecuta en la misma transacción que la acción que genera el aviso.
// Los destinatarios individuales proceden de la práctica o solicitud validada.
function notificar(PDO $db, int|string $para, string $asunto, string $mensaje, string $destino, ?int $informe=null): void
{
    $version=esquemaAvisos($db);
    if (!$version || !$para) return;
    $filtro=is_int($para)?'id=?':'rol=?';
    $columna=$version===2?',destino':'';
    $valor=$version===2?',?':'';
    $destinatarios=consultaFlujo($db,"SELECT id,correo,rol FROM usuarios WHERE activo=1 AND $filtro",[$para])->fetchAll();
    static $colaManual=null;
    if ($colaManual===null) {
        $colaManual=(bool)$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE()
            AND table_name='correos_notificacion'")->fetchColumn()
            && !(bool)$db->query("SELECT 1 FROM information_schema.triggers WHERE trigger_schema=DATABASE()
                AND trigger_name='sgpp_encolar_correo'")->fetchColumn();
    }
    foreach ($destinatarios as $destinatario) {
        $datos=[$destinatario['id'],$informe,$asunto,$mensaje,relojLima()->format('Y-m-d H:i:s')];
        if ($version===2) $datos[]=$destino;
        consultaFlujo($db,"INSERT INTO notificaciones(destinatario_id,informe_id,asunto,mensaje,enviada_en$columna)
            VALUES (?,?,?,?,?$valor)",$datos);
        if ($colaManual && in_array($destinatario['rol'],['director','jefe','supervisor','estudiante'],true)
            && correoInstitucional(strtolower(trim($destinatario['correo'])))) {
            consultaFlujo($db,'INSERT INTO correos_notificacion(notificacion_id,correo,disponible_en)
                VALUES (?, ?, UTC_TIMESTAMP())',[$db->lastInsertId(),strtolower(trim($destinatario['correo']))]);
        }
    }
}

function avisarTramite(PDO $db, int $id, string $paso): void
{
    $t=consultaFlujo($db,'SELECT s.estudiante_id,s.jefe_revisor_id,u.nombre,t.empresa,t.etapa
        FROM solicitudes s JOIN tramites_practica t ON t.solicitud_id=s.id
        JOIN usuarios u ON u.id=s.estudiante_id WHERE s.id=?',[$id])->fetch();
    $alumno=(int)$t['estudiante_id'];
    $contexto=$t['nombre'].' · '.$t['empresa'];
    [$para,$asunto,$mensaje]=match($paso) {
        'solicitar'=>['director','Solicitud de carta de presentación',$contexto.' · Revisa la solicitud de carta.'],
        'emitir'=>[$alumno,'Carta de presentación disponible','Descarga tu carta para '.$t['empresa'].'.'],
        'inscribir'=>['director','Solicitud de inscripción',$contexto.' · Revisa la aceptación de la empresa.'],
        'derivar'=>['jefe','Inscripción derivada por Dirección',$contexto.' · Verifica el requisito y propón un supervisor.'],
        'proponer'=>['director','Propuesta de supervisor',$contexto.' · Falta registrar la resolución.'],
        'designar'=>[(int)$t['jefe_revisor_id'],'Resolución registrada',$contexto.' · La práctica ya está asignada.'],
        'observar','devolver'=>[$alumno,$t['etapa']==='corregir_carta'?'Solicitud de carta observada':'Inscripción observada',
            $t['empresa'].' · Revisa las correcciones solicitadas.']
    };
    notificar($db,$para,$asunto,$mensaje,'./#tramite-'.$id);
}

function avisarPractica(PDO $db, array $p, string $accion, array $usuario): void
{
    $id=(int)$p['id'];
    $alumno=(int)$p['estudiante_id'];
    $docente=(int)$p['supervisor_id'];
    $contexto=$p['empresa'].' · '.$p['semestre'];
    $origen=$usuario['nombre'].' · '.$contexto;
    $ficha='./#practica-'.$id;
    $asistencia='./?vista=asistencia&practica='.$id;
    $informe=(int)$p['informe_final_id'];
    switch ($accion) {
        case 'enviar_plan':
            notificar($db,$docente,'Plan de trabajo por revisar',$origen,'./#plan-'.$id);
            break;
        case 'aprobar_plan':
        case 'observar_plan':
            notificar($db,$alumno,$accion==='aprobar_plan'?'Plan de trabajo aprobado':'Plan de trabajo observado',
                $origen,'./#plan-'.$id);
            break;
        case 'salida':
        case 'jornada':
        case 'aprobar_dia':
        case 'observar_dia':
            $envio=in_array($accion,['salida','jornada'],true);
            if ($envio) {
                $fecha=$accion==='salida'?relojLima()->format('Y-m-d'):campoFlujo('fecha');
            } else {
                $fecha=consultaFlujo($db,'SELECT fecha FROM asistencias WHERE id=? AND practica_id=?',
                    [campoFlujo('dia'),$id])->fetchColumn();
            }
            $asunto=match($accion) {
                'aprobar_dia'=>'Asistencia aprobada',
                'observar_dia'=>'Asistencia observada',
                default=>'Asistencia por revisar'
            };
            notificar($db,$envio?$docente:$alumno,$asunto,date('d/m/Y',strtotime($fecha)).' · '.$origen,
                $asistencia.'&mes='.substr($fecha,0,7).'#dia-'.$fecha);
            break;
        case 'visita':
            notificar($db,$alumno,'Visita de supervisión registrada',$origen,
                $asistencia.'&seccion=3&mes='.substr(campoFlujo('fecha'),0,7).'#anexos');
            break;
        case 'evaluacion_empresa':
            notificar($db,$docente,'Evaluación de la empresa recibida',$origen,$asistencia.'&seccion=5#anexos');
            break;
        case 'enviar_avance':
        case 'aceptar_avance':
        case 'observar_avance':
            $envio=$accion==='enviar_avance';
            $avance=$envio
                ? consultaFlujo($db,"SELECT id,numero_mes FROM informes WHERE practica_id=? AND tipo='mensual' AND numero_mes=?",
                    [$id,campoFlujo('mes')])->fetch()
                : consultaFlujo($db,'SELECT id,numero_mes FROM informes WHERE practica_id=? AND id=?',
                    [$id,campoFlujo('informe_id')])->fetch();
            $estado=match($accion) {
                'enviar_avance'=>'por revisar','aceptar_avance'=>'aceptado','observar_avance'=>'observado'
            };
            notificar($db,$envio?$docente:$alumno,'Avance del mes '.$avance['numero_mes'].' '.$estado,$origen,
                './#avance-'.$id.'-'.$avance['numero_mes'],(int)$avance['id']);
            break;
        case 'enviar_informe':
            $informe=(int)consultaFlujo($db,'SELECT informe_final_id FROM practicas WHERE id=?',[$id])->fetchColumn();
            notificar($db,$docente,'Informe final por revisar',$origen,$ficha,$informe);
            break;
        case 'observar':
            notificar($db,$alumno,'Informe final observado',ROLES[$usuario['rol']].' · '.$contexto,$ficha,$informe);
            break;
        case 'aprobar_asesor':
            $nombre=consultaFlujo($db,'SELECT nombre FROM usuarios WHERE id=?',[$alumno])->fetchColumn();
            notificar($db,'jefe','Informe final aprobado por el supervisor',$nombre.' · Revisa el expediente para remitirlo a Dirección.',$ficha,$informe);
            notificar($db,$alumno,'Informe final en Jefatura','Tu supervisor aprobó el informe. '.(pagosActivos($db) && consultaFlujo($db,'SELECT 1 FROM pagos_certificado WHERE practica_id=?',[$id])->fetchColumn()
                ? 'Tu comprobante del certificado ya está registrado.' : 'Ya puedes realizar el pago del certificado y adjuntar tu comprobante.').' '.$contexto,'./#pago-'.$id,$informe);
            break;
        case 'registrar_pago':
            $remitido = $p['estado'] === 'aprobado';
            $destino = $remitido ? './?expediente='.$informe.'#expediente-'.$informe : './#pago-'.$id;
            notificar($db,$remitido ? 'director' : 'jefe','Comprobante del certificado recibido',$origen,$destino,$informe);
            break;
        case 'remitir_expediente':
            $nombre=consultaFlujo($db,'SELECT nombre FROM usuarios WHERE id=?',[$alumno])->fetchColumn();
            notificar($db,'director','Expediente recibido',$nombre.' · Informe final remitido por Jefatura.',
                './?expediente='.$informe.'#expediente-'.$informe,$informe);
            notificar($db,$alumno,'Expediente remitido a Dirección',$contexto,$ficha,$informe);
            break;
    }
}

// Solo rutas internas de los módulos que generan avisos.
function enlaceAviso(?string $ruta): string
{
    if ($ruta && preg_match('~^\./(?:#(?:pago|plan|practica|tramite)-\d+|#avance-\d+-[12]|\?expediente=\d+#expediente-\d+|\?vista=asistencia&practica=\d+(?:&seccion=[35])?(?:&mes=\d{4}-\d{2})?#(?:anexos|dia-\d{4}-\d{2}-\d{2}))$~D',$ruta)) {
        return $ruta;
    }
    return './';
}

function bandejaAvisos(PDO $db, int $uid): array
{
    $version=esquemaAvisos($db);
    if (!$version) return ['disponible'=>false,'pendientes'=>0,'items'=>[]];
    $pendientes=(int)consultaFlujo($db,'SELECT COUNT(*) FROM notificaciones WHERE destinatario_id=? AND leida_en IS NULL',[$uid])->fetchColumn();
    $salida=['disponible'=>true,'pendientes'=>$pendientes];
    if (($_GET['avisos']??'')==='contador') return $salida;
    $filtro=($_GET['filtro']??'')==='pendientes'?' AND leida_en IS NULL':'';
    $antes=$_GET['antes']??'';
    $params=[$uid];
    if (is_string($antes) && ctype_digit($antes)) {
        $filtro.=' AND id<?';
        $params[]=$antes;
    }
    $destino=$version===2?'destino':'NULL AS destino';
    $filas=consultaFlujo($db,"SELECT id,asunto,mensaje,enviada_en,leida_en,$destino FROM notificaciones
        WHERE destinatario_id=? $filtro ORDER BY id DESC LIMIT 9",$params)->fetchAll();
    $salida['mas']=count($filas)>8;
    $salida['items']=[];
    foreach (array_slice($filas,0,8) as $fila) {
        $salida['items'][]=[
            'id'=>(string)$fila['id'],'asunto'=>$fila['asunto'],'mensaje'=>$fila['mensaje'],
            'fecha'=>date('d/m/Y H:i',strtotime($fila['enviada_en'])),
            'leida'=>$fila['leida_en']!==null,'enlace'=>enlaceAviso($fila['destino'])
        ];
    }
    return $salida;
}

function leerAvisos(PDO $db, int $uid): void
{
    $id=campoFlujo('aviso');
    $todos=campoFlujo('accion')==='leer_todos';
    if (!ctype_digit($id) || !esquemaAvisos($db)) throw new DomainException('Aviso no disponible.');
    $operador=$todos?'<=':'=';
    consultaFlujo($db,"UPDATE notificaciones SET leida_en=? WHERE destinatario_id=? AND id $operador ? AND leida_en IS NULL",
        [relojLima()->format('Y-m-d H:i:s'),$uid,$id]);
}
