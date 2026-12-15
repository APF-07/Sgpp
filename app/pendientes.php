<?php
declare(strict_types=1);

// Las tareas se calculan con el estado vigente. Leer una notificación no las resuelve.
function pendientesPanel(array $user, array $practicas, array $tramites, ?array $planes,
    array $avances, array $avisos, array $jornadas, DateTimeImmutable $hoy): array
{
    $rol = $user['rol'];
    $alumno = $rol === 'estudiante';
    $docente = $rol === 'supervisor';
    $fecha = $hoy->format('Y-m-d');
    $lista = [];
    $agregar = static function (string $tipo, string $titulo, string $detalle, string $url,
        int $prioridad = 3, ?string $limite = null) use (&$lista, $hoy): void {
        $plazo = '';
        if ($limite !== null) {
            $fin = new DateTimeImmutable($limite, $hoy->getTimezone());
            $dias = (int)$hoy->diff($fin)->format('%r%a');
            $plazo = match (true) {
                $dias < 0 => 'Venció el '.$fin->format('d/m/Y'),
                $dias === 0 => 'Vence hoy',
                $dias === 1 => 'Vence mañana',
                default => 'Hasta el '.$fin->format('d/m/Y')
            };
            $prioridad = $dias <= 2 ? 0 : 2;
        }
        $lista[] = compact('tipo','titulo','detalle','url','prioridad','limite','plazo');
    };
    $acciones = match ($rol) {
        'director' => ['solicitada'=>'Revisar solicitud de carta', 'inscripcion'=>'Revisar inscripción',
            'propuesta'=>'Registrar resolución y designar supervisor'],
        'jefe' => ['revision'=>'Validar requisitos y proponer supervisor'],
        'estudiante' => ['corregir_carta'=>'Corregir solicitud de carta', 'emitida'=>'Adjuntar aceptación de la empresa',
            'observada'=>'Corregir inscripción'],
        'supervisor' => []
    };
    foreach ($tramites as $t) {
        if (isset($acciones[$t['etapa']])) {
            $detalle = ($alumno ? $t['empresa'] : $t['nombre']).' · '.$t['semestre'].' · Solicitud #'.$t['id'];
            $agregar('Trámites', $acciones[$t['etapa']], $detalle, '#tramite-'.$t['id'], $alumno ? 1 : 3);
        }
    }
    if ($rol === 'director') {
        foreach ($avisos as $a) {
            if (!$a['certificado_id'] && $a['practica_id'] && $a['aprobado_por_asesor'] && $a['version_pago']) {
                $id = (int)$a['informe_id'];
                $agregar('Certificados', 'Verificar entrega y expedir certificado',
                    $a['estudiante'].' · '.$a['semestre'], '?expediente='.$id.'#expediente-'.$id);
            }
        }
    } else {
        foreach ($practicas as $p) {
            $id = (int)$p['id'];
            $detalle = ($alumno ? ($p['empresa'] ?: 'Práctica #'.$id) : $p['estudiante']).' · '.$p['semestre'];
            $enCurso = $p['estado'] === 'en_practicas' && $p['supervisor_id'];
            $plan = $planes[$id][0]['estado'] ?? null;
            if ($docente && $plan === 'en_revision') {
                $agregar('Planes', 'Revisar plan de trabajo', $detalle, '#plan-'.$id);
            } elseif ($alumno && $planes !== null && $enCurso && ($plan === 'observado' || (!$plan && (!$p['fecha_fin'] || $p['fecha_fin'] >= $fecha)))) {
                $agregar('Planes', $plan ? 'Corregir plan de trabajo' : 'Enviar plan de trabajo',
                    $detalle, '#plan-'.$id, $plan ? 1 : 3);
            }
            foreach ($avances[$id] ?? [] as $mes => $avance) {
                if (($docente && $avance['estado'] === 'en_supervision' && $avance['version_id']) ||
                    ($alumno && $enCurso && $avance['estado'] === 'observado' && $p['fecha_inicio'] && $p['fecha_inicio'] <= $fecha)) {
                    $agregar('Informes', ($docente ? 'Revisar' : 'Corregir').' avance del mes '.$mes,
                        $detalle, './#avance-'.$id.'-'.$mes, $alumno ? 1 : 3);
                }
            }
            foreach ($jornadas[$id] ?? [] as $dia) {
                $diaFecha = $dia['fecha'];
                $url = '?vista=asistencia&practica='.$id.'&mes='.substr($diaFecha,0,7);
                $textoDia = $detalle.' · '.date('d/m/Y', strtotime($diaFecha));
                if ($docente) {
                    $agregar('Asistencia', 'Revisar jornada', $textoDia, $url.'#dia-'.$diaFecha);
                } elseif ($alumno && $enCurso) {
                    $abierta = $dia['estado'] === 'abierta';
                    $salida = $abierta && $diaFecha === $fecha;
                    $agregar('Asistencia', $salida ? 'Marcar salida' : ($abierta ? 'Completar jornada' : 'Corregir asistencia'),
                        $textoDia, $url.($salida ? '' : '&corregir='.$diaFecha).'#marcar', 1);
                }
            }
            $revision = $p['estado_informe'];
            if ($alumno && !$p['certificado_id'] && !$p['version_pago'] && $p['aprobado_por_asesor']
                && in_array($revision,['en_jefatura','aprobado'],true)) {
                $agregar('Certificados', 'Adjuntar comprobante del certificado', $detalle, './#pago-'.$id, 1);
            }
            if (($docente && $revision === 'en_supervision') || ($rol === 'jefe' && $revision === 'en_jefatura')) {
                $limite = $docente && $p['subida_en'] ? limiteInforme($p['subida_en'],15) : null;
                $agregar('Informes', $docente ? 'Revisar informe final' : ($p['version_pago'] ? 'Revisar comprobante y remitir expediente' : 'Revisar informe en Jefatura'),
                    $detalle, './#final-'.$id, 2, $limite);
            } elseif ($alumno && $enCurso && ($revision === null || $revision === 'observado')
                && $p['fecha_fin'] && $p['fecha_fin'] <= $fecha) {
                $limite = plazoEstudiante($p);
                $vencido = $limite && $limite < $fecha;
                $titulo = $revision ? 'Corregir informe final' : 'Enviar informe final';
                if ($vencido) $titulo = 'Consultar a Jefatura por el plazo vencido';
                elseif (!puedeEnviarInforme($p)) $titulo = 'Completar horas para el informe final';
                $agregar('Informes', $titulo, $detalle, './#final-'.$id, 2, $limite);
            }
        }
    }
    usort($lista, static fn($a,$b) => [$a['prioridad'],$a['limite']] <=> [$b['prioridad'],$b['limite']]);
    return $lista;
}

function jornadasDelPanel(PDO $db, array $user): array
{
    $filtro = match ($user['rol']) {
        'supervisor' => "p.supervisor_id=? AND a.estado='pendiente'",
        'estudiante' => "p.estudiante_id=? AND a.estado IN ('observada','abierta')",
    };
    $filas = consultaFlujo($db,"SELECT a.practica_id,a.fecha,a.estado FROM asistencias a
        JOIN practicas p ON p.id=a.practica_id WHERE $filtro ORDER BY a.fecha DESC", [$user['id']]);
    $resultado = [];
    foreach ($filas as $fila) $resultado[$fila['practica_id']][] = $fila;
    return $resultado;
}
