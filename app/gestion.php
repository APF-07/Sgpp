<?php
declare(strict_types=1);

const GESTIONES = ['usuarios'=>'Usuarios', 'empresas'=>'Empresas', 'convenios'=>'Convenios'];

function moduloJefe(array $user): string
{
    $modulo = $_GET['gestion'] ?? '';
    if ($user['rol'] !== 'jefe' || !is_string($modulo) || !isset(GESTIONES[$modulo])) {
        http_response_code(403);
        throw new DomainException('Esta sección es exclusiva de Jefatura.');
    }
    return $modulo;
}

function permitePdfConvenio(PDO $db): bool
{
    return (bool)$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name='archivos_convenio'")->fetchColumn();
}

function descargarConvenio(PDO $db, array $user): never
{
    $id = $_GET['pdf'];
    if (moduloJefe($user)==='convenios' && is_string($id) && ctype_digit($id) && permitePdfConvenio($db)) {
        $pdf = consultaFlujo($db,'SELECT contenido FROM archivos_convenio WHERE convenio_id=?',[$id])->fetchColumn();
        if ($pdf) {
            header('Content-Type: application/pdf');
            header("Content-Disposition: attachment; filename=convenio-$id.pdf");
            header('X-Content-Type-Options: nosniff');
            echo $pdf;
            exit;
        }
    }
    http_response_code(404);
    exit('Archivo no disponible.');
}

function textoGestion(string $campo, int $max, bool $obligatorio=true): ?string
{
    $valor = campoFlujo($campo);
    if ($valor==='' && !$obligatorio) return null;
    if ($valor==='' || !mb_check_encoding($valor,'UTF-8') || mb_strlen($valor)>$max) {
        throw new DomainException('Completa los campos obligatorios y revisa la longitud de los datos.');
    }
    return $valor;
}

function guardarCuenta(PDO $db, int $id, ?array $previo): void
{
    $nombre = textoGestion('nombre',150);
    $correo = strtolower(textoGestion('correo',254));
    if ($correo !== strtolower($previo['correo'] ?? '') &&
        (!filter_var($correo,FILTER_VALIDATE_EMAIL) || !str_ends_with($correo,'@undac.edu.pe'))) {
        throw new DomainException('Usa un correo institucional válido de @undac.edu.pe.');
    }
    if ($id) {
        consultaFlujo($db,'UPDATE usuarios SET nombre=?,correo=? WHERE id=?',[$nombre,$correo,$id]);
        return;
    }
    $rol = campoFlujo('rol');
    if (!in_array($rol,['estudiante','supervisor'],true)) {
        throw new DomainException('Selecciona estudiante o supervisor.');
    }
    $clave = $_POST['clave'] ?? null;
    if (!is_string($clave) || !mb_check_encoding($clave,'UTF-8') || mb_strlen(trim($clave))<12 ||
        strlen($clave)>72 || str_contains($clave,"\0") || $clave!==($_POST['confirmar']??null)) {
        throw new DomainException('Las contraseñas deben coincidir y tener al menos 12 caracteres y hasta 72 bytes.');
    }
    consultaFlujo($db,'INSERT INTO usuarios(nombre,correo,rol,contrasena) VALUES (?,?,?,?)',
        [$nombre,$correo,$rol,password_hash($clave,PASSWORD_DEFAULT)]);
}

function guardarEmpresa(PDO $db, int $id): void
{
    $razon = textoGestion('razon_social',180);
    $ruc = textoGestion('ruc',11,false);
    $email = textoGestion('correo_contacto',254,false);
    $tel = textoGestion('telefono_contacto',32,false);
    $dir = textoGestion('direccion',255,false);
    if ($ruc!==null && !preg_match('/^[0-9]{11}$/D',$ruc)) {
        throw new DomainException('El RUC debe contener 11 dígitos.');
    }
    if ($email!==null && !filter_var($email,FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('Revisa el correo de contacto de la empresa.');
    }
    if ($tel!==null && !preg_match('/^[+0-9() .-]{6,32}$/D',$tel)) {
        throw new DomainException('Revisa el número de contacto.');
    }
    $args = [$razon,$ruc,$email,$tel,$dir];
    if ($id) {
        $args[]=$id;
        consultaFlujo($db,'UPDATE empresas SET razon_social=?,ruc=?,correo_contacto=?,telefono_contacto=?,direccion=? WHERE id=?',$args);
    } else {
        consultaFlujo($db,'INSERT INTO empresas(razon_social,ruc,correo_contacto,telefono_contacto,direccion) VALUES (?,?,?,?,?)',$args);
    }
}

function guardarConvenio(PDO $db, int $id, ?array $previo, int $jefe): void
{
    $empresa = campoFlujo('empresa_id');
    $codigo = textoGestion('codigo',64);
    $inicio = campoFlujo('fecha_inicio');
    $fin = campoFlujo('fecha_fin');
    if (!fechaFlujo($inicio) || !fechaFlujo($fin) || $inicio<'1000-01-01' || $fin<$inicio) {
        throw new DomainException('Revisa la vigencia. El fin debe ser igual o posterior al inicio.');
    }
    if (!$id) {
        if (!ctype_digit($empresa) || !consultaFlujo($db,'SELECT id FROM empresas WHERE id=? AND activo=1 FOR UPDATE',[$empresa])->fetchColumn()) {
            throw new DomainException('Selecciona una empresa activa.');
        }
    } elseif ($empresa!==(string)$previo['empresa_id']) {
        throw new DomainException('La empresa de un convenio registrado no se puede sustituir.');
    }
    $args = [$codigo,$inicio,$fin,(int)(campoFlujo('firmado')==='1')];
    if ($id) {
        $args[]=$id;
        consultaFlujo($db,'UPDATE convenios SET codigo=?,fecha_inicio=?,fecha_fin=?,firmado=? WHERE id=?',$args);
    } else {
        $args[]=$empresa;
        consultaFlujo($db,'INSERT INTO convenios(codigo,fecha_inicio,fecha_fin,firmado,empresa_id) VALUES (?,?,?,?,?)',$args);
        $id=(int)$db->lastInsertId();
    }
    if (($_FILES['pdf']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
        if (!permitePdfConvenio($db)) throw new DomainException('Importa gestion_jefatura.sql para adjuntar el PDF.');
        consultaFlujo($db,'INSERT INTO archivos_convenio(convenio_id,contenido,actualizado_por) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE contenido=VALUES(contenido),actualizado_por=VALUES(actualizado_por),actualizado_en=NOW()',
            [$id,leerPdfInforme('pdf'),$jefe]);
    }
}

function procesarGestion(PDO $db, array $user): string
{
    $tabla = moduloJefe($user);
    $paso = campoFlujo('operacion');
    $clave = campoFlujo('id');
    if (!ctype_digit($clave) || (string)(int)$clave!==$clave) throw new DomainException('Identificador inválido.');
    $id = (int)$clave;
    $db->beginTransaction();
    try {
        $previo = null;
        if ($id) {
            // Los nombres de tabla proceden exclusivamente de GESTIONES.
            $campos = match ($tabla) {
                'usuarios'=>'id,correo,activo,rol',
                'empresas'=>'id,activo',
                'convenios'=>'id,empresa_id'
            };
            $previo = consultaFlujo($db,"SELECT $campos FROM $tabla WHERE id=? FOR UPDATE",[$id])->fetch();
            if (!$previo || ($tabla==='usuarios' && !in_array($previo['rol'],['estudiante','supervisor'],true))) {
                throw new DomainException('Registro no disponible para Jefatura.');
            }
        }
        if ($paso==='guardar') {
            match ($tabla) {
                'usuarios'=>guardarCuenta($db,$id,$previo),
                'empresas'=>guardarEmpresa($db,$id),
                'convenios'=>guardarConvenio($db,$id,$previo,(int)$user['id'])
            };
            $mensaje = $id ? 'Cambios guardados.' : 'Registro creado correctamente.';
        } elseif ($id && $tabla!=='convenios' && in_array($paso,['activar','desactivar'],true)) {
            $activo = (int)($paso==='activar');
            consultaFlujo($db,"UPDATE $tabla SET activo=? WHERE id=?",[$activo,$id]);
            $mensaje = $activo ? 'Registro reactivado.' : 'Registro desactivado. Se conserva el historial.';
        } else {
            throw new DomainException('Operación no disponible.');
        }
        $db->commit();
        return $mensaje;
    } catch (Throwable $ex) {
        $db->rollBack();
        if ($ex instanceof PDOException && ($ex->errorInfo[1]??0)===1062) {
            throw new DomainException(match($tabla) {
                'usuarios'=>'Ese correo ya está registrado.',
                'empresas'=>'Ese RUC ya está registrado.',
                'convenios'=>'Ese código de convenio ya está registrado.'
            });
        }
        throw $ex;
    }
}
