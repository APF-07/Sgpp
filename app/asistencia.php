<?php
declare(strict_types=1);

const INCIDENCIAS = [
    'P'=>'Permiso','FI'=>'Falta injustificada','FJ'=>'Falta justificada','E'=>'Enfermedad',
    'S'=>'Suspensión','AP'=>'Autorización personal','AC'=>'Autorización comisión','O'=>'Otros'
];
const FICHA_DATOS = [
    'numero'=>'N.º de registro','codigo'=>'Código de matrícula','fecha_registro'=>'Fecha de registro',
    'domicilio'=>'Domicilio del estudiante','telefono'=>'Teléfono del estudiante',
    'direccion'=>'Dirección del centro','telefono_cp'=>'Teléfono del centro','distrito'=>'Distrito',
    'provincia'=>'Provincia','region'=>'Región','horario'=>'Horario','renovacion'=>'Renovación o ampliación',
    'hasta'=>'Ampliación hasta','gerencia'=>'Gerencia','oficina'=>'Departamento u oficina',
    'jefe_area'=>'Jefe de área','jefe_directo'=>'Jefe directo','pago'=>'Remuneración o propina mensual'
];
const GUIA_INFORME = [
    'Carátula y contracarátula','Dedicatoria, índice general e introducción',
    'Capítulo I · Aspectos generales de la empresa, objetivos, alcances y limitaciones',
    'Capítulo II · Bases teóricas',
    'Capítulo III · Resultados, actividades, personal que intervino y logros',
    'Conclusiones y recomendaciones o sugerencias','Bibliografía y anexos'
];
const ACCIONES_ASISTENCIA = [
    'estudiante'=>['entrada','salida','jornada','ficha','guardar_guia','evaluacion_empresa'],
    'supervisor'=>['aprobar_dia','observar_dia','visita']
];

function asistenciaActiva(PDO $db): bool
{
    return (int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name IN ('asistencias','fichas_practica','visitas_practica','evaluacion_empresa_pdf')")->fetchColumn()===4;
}

function relojLima(): DateTimeImmutable
{
    return new DateTimeImmutable('now',new DateTimeZone('America/Lima'));
}

function minutosDia(array $fila): int
{
    if (!$fila['salida'] || !$fila['entrada']) return 0;
    $min = static fn(string $hora):int => 60*(int)substr($hora,0,2)+(int)substr($hora,3,2);
    return $min($fila['salida'])-$min($fila['entrada']);
}

function validarFechaDia(string $fecha, array $p, string $hoy): void
{
    if (!fechaFlujo($fecha) || $fecha<'1000-01-01' || $fecha>$hoy ||
        ($p['fecha_inicio'] && $fecha<$p['fecha_inicio']) || ($p['fecha_fin'] && $fecha>$p['fecha_fin'])) {
        throw new DomainException('Elige una fecha dentro del período de prácticas y no posterior a hoy.');
    }
}

function guardarFicha(PDO $db, int $id, bool $guia): void
{
    $datos=json_decode((string)consultaFlujo($db,'SELECT datos FROM fichas_practica WHERE practica_id=? FOR UPDATE',[$id])->fetchColumn(),true)??[];
    if ($guia) {
        $datos['guia']=[];
        foreach (GUIA_INFORME as $i=>$texto) {
            if (campoFlujo('guia_'.$i)==='1') $datos['guia'][]=$i;
        }
    } else {
        foreach (FICHA_DATOS as $key=>$label) {
            $valor=campoFlujo($key);
            if (mb_strlen($valor)>120 || !mb_check_encoding($valor,'UTF-8') ||
                ($valor!=='' && in_array($key,['fecha_registro','hasta'],true) && !fechaFlujo($valor))) {
                throw new DomainException('Revisa el campo '.$label.'.');
            }
            $datos[$key]=$valor;
        }
    }
    consultaFlujo($db,'INSERT INTO fichas_practica(practica_id,datos) VALUES(?,?)
        ON DUPLICATE KEY UPDATE datos=VALUES(datos)',[$id,json_encode($datos,JSON_THROW_ON_ERROR)]);
}

function revisarDia(PDO $db, array $p, int $uid, bool $observar, DateTimeImmutable $ahora): void
{
    $dia=consultaFlujo($db,'SELECT * FROM asistencias WHERE practica_id=? AND id=? FOR UPDATE',
        [$p['id'],campoFlujo('dia')])->fetch();
    if (!$dia || $dia['estado']!=='pendiente' || campoFlujo('revision')!==(string)$dia['revision']) {
        throw new DomainException('La jornada cambió o ya fue revisada. Actualiza la lista.');
    }
    $nota=$observar?campoFlujo('observacion'):null;
    if ($observar && ($nota==='' || mb_strlen($nota)>1000)) {
        throw new DomainException('Indica la corrección necesaria en un máximo de 1000 caracteres.');
    }
    $registro=null;
    if (!$observar && !$dia['incidencia']) {
        $minutos=minutosDia($dia);
        if ($minutos<=0 || consultaFlujo($db,'SELECT id FROM registros_horas WHERE practica_id=? AND fecha=? FOR UPDATE',
            [$p['id'],$dia['fecha']])->fetchColumn()) {
            throw new DomainException('No se pudo contabilizar la jornada. Comprueba las horas anteriores.');
        }
        // Redondear una sola vez el total de minutos, sin alterar el saldo histórico.
        $previos=(int)consultaFlujo($db,"SELECT COALESCE(SUM(TIME_TO_SEC(salida)-TIME_TO_SEC(entrada)),0) DIV 60
            FROM asistencias WHERE practica_id=? AND estado='aprobada'",[$p['id']])->fetchColumn();
        $incremento=round(($previos+$minutos)/60,2)-round($previos/60,2);
        consultaFlujo($db,'INSERT INTO registros_horas(practica_id,fecha,horas,actividad) VALUES(?,?,?,?)',
            [$p['id'],$dia['fecha'],round($minutos/60,2),$dia['actividad']]);
        $registro=$db->lastInsertId();
        consultaFlujo($db,'UPDATE practicas SET horas_registradas=horas_registradas+? WHERE id=?',
            [number_format($incremento,2,'.',''),$p['id']]);
    }
    consultaFlujo($db,'UPDATE asistencias SET estado=?,observacion=?,revisado_por=?,revisado_en=?,registro_id=? WHERE id=?',
        [$observar?'observada':'aprobada',$nota,$uid,$ahora->format('Y-m-d H:i:s'),$registro,$dia['id']]);
}

// procesarFlujo comprueba el rol, la asignación y bloquea la práctica en la misma transacción.
function procesarAsistencia(PDO $db, array $p, int $uid, string $accion): void
{
    if (!asistenciaActiva($db)) throw new DomainException('La asistencia todavía no está habilitada.');
    $id=(int)$p['id'];
    $ahora=relojLima();
    $hoy=$ahora->format('Y-m-d');
    $hora=$ahora->format('H:i');
    if ($accion==='ficha' || $accion==='guardar_guia') {
        guardarFicha($db,$id,$accion==='guardar_guia');
        return;
    }
    if ($accion==='evaluacion_empresa') {
        consultaFlujo($db,'INSERT INTO evaluacion_empresa_pdf(practica_id,contenido) VALUES (?,?)
            ON DUPLICATE KEY UPDATE contenido=VALUES(contenido)',[$id,leerPdfInforme('evaluacion')]);
        return;
    }
    if (in_array($accion,['aprobar_dia','observar_dia'],true)) {
        revisarDia($db,$p,$uid,$accion==='observar_dia',$ahora);
        return;
    }
    $fecha=in_array($accion,['entrada','salida'],true)?$hoy:campoFlujo('fecha');
    validarFechaDia($fecha,$p,$hoy);
    $actividad=campoFlujo('actividad');
    if ($accion==='visita') {
        $nota=campoFlujo('observacion');
        if (!$actividad || mb_strlen($actividad)>500 || mb_strlen($nota)>500) throw new DomainException('Revisa la actividad y la observación de la visita.');
        consultaFlujo($db,'INSERT INTO visitas_practica(practica_id,supervisor_id,fecha,actividad,observacion)
            VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE actividad=VALUES(actividad),observacion=VALUES(observacion),supervisor_id=VALUES(supervisor_id)',
            [$id,$uid,$fecha,$actividad,$nota]);
        return;
    }
    if ($p['estado']!=='en_practicas' || !$p['supervisor_id']) throw new DomainException('Se necesita una práctica en curso con supervisor.');
    if (consultaFlujo($db,'SELECT id FROM registros_horas WHERE practica_id=? AND fecha=? FOR UPDATE',[$id,$fecha])->fetchColumn()) {
        throw new DomainException('Ya se contabilizaron horas para esa fecha.');
    }
    $dia=consultaFlujo($db,'SELECT * FROM asistencias WHERE practica_id=? AND fecha=? FOR UPDATE',[$id,$fecha])->fetch();
    if ($accion==='entrada') {
        if ($dia) throw new DomainException('Ya existe un registro para hoy.');
        consultaFlujo($db,"INSERT INTO asistencias(practica_id,fecha,entrada,estado,origen) VALUES(?,?,?,'abierta','reloj')",[$id,$hoy,$hora]);
        return;
    }
    $reloj=$accion==='salida';
    if ($reloj && ($dia['estado']??'')!=='abierta') throw new DomainException('Primero marca la entrada de hoy.');
    if (!$reloj && $dia && !in_array($dia['estado'],['abierta','observada'],true)) {
        throw new DomainException('El registro de esa fecha ya está enviado o aprobado.');
    }
    if ($actividad==='' || mb_strlen($actividad)>255) throw new DomainException('Describe la actividad o incidencia en un máximo de 255 caracteres.');
    $incidencia=$reloj?'':campoFlujo('incidencia');
    $entrada=$salida=null;
    if ($incidencia!=='') {
        if (!isset(INCIDENCIAS[$incidencia])) throw new DomainException('Incidencia desconocida.');
    } else {
        $entrada=$reloj?substr($dia['entrada'],0,5):campoFlujo('entrada');
        $salida=$reloj?$hora:campoFlujo('salida');
        $patron='/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
        if (!preg_match($patron,$entrada) || !preg_match($patron,$salida) || $salida<=$entrada || ($fecha===$hoy && $salida>$hora)) {
            throw new DomainException('La salida debe ser posterior a la entrada, del mismo día y no estar en el futuro.');
        }
    }
    $args=[$entrada,$salida,$incidencia?:null,$actividad,$reloj?'reloj':'manual'];
    if ($dia) {
        $args[]=$dia['id'];
        consultaFlujo($db,"UPDATE asistencias SET entrada=?,salida=?,incidencia=?,actividad=?,origen=?,estado='pendiente',
            revision=revision+1,observacion=NULL,revisado_por=NULL,revisado_en=NULL WHERE id=?",$args);
    } else {
        $args[]=$id;
        $args[]=$fecha;
        consultaFlujo($db,"INSERT INTO asistencias(entrada,salida,incidencia,actividad,origen,practica_id,fecha,estado)
            VALUES(?,?,?,?,?,?,?,'pendiente')",$args);
    }
}
