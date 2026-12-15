<?php
declare(strict_types=1);

if (($user['rol'] ?? '')!=='jefe' || !isset(GESTIONES[$gestion])) {
    http_response_code(403);
    exit;
}
$cuentas = $gestion==='usuarios';
$entidades = $gestion==='empresas';
$acuerdos = $gestion==='convenios';
[$nuevo,$ayuda,$buscar] = match ($gestion) {
    'usuarios'=>['Nuevo usuario','Administra las cuentas de estudiantes y supervisores.','Nombre o correo'],
    'empresas'=>['Nueva empresa','Registra los centros de prácticas y sus datos de contacto.','Razón social o RUC'],
    'convenios'=>['Nuevo convenio','Consulta las fechas, firmas y documentos de cada empresa.','Código o empresa']
};
$busqueda = is_string($_GET['q']??null) ? mb_substr(trim($_GET['q']),0,100) : '';
$pagina = max(1,(int)($_GET['pagina']??1));
$hoy = (new DateTimeImmutable('today',new DateTimeZone('America/Lima')))->format('Y-m-d');
$inicioGestion = '?gestion='.$gestion;
$edicion = isset($_GET['editar']) && is_string($_GET['editar']) && ctype_digit($_GET['editar']) ? (int)$_GET['editar'] : 0;
$formulario = $edicion || isset($_GET['nuevo']);
$registro = [];
$opcionesEmpresa = [];
$estadoConvenio = static function(array $r) use ($hoy): array {
    if ($r['fecha_fin']<$hoy) return ['Vencido','inactivo'];
    if (!$r['firmado']) return ['Sin firma','pendiente'];
    return $r['fecha_inicio']>$hoy ? ['Por iniciar','pendiente'] : ['Vigente','activo'];
};
try {
    $db = database();
    $conPdf = $acuerdos && permitePdfConvenio($db);
    $hayPdf = $conPdf ? 'EXISTS(SELECT 1 FROM archivos_convenio a WHERE a.convenio_id=t.id)' : '0';
    [$campos,$origen,$criterio,$orden] = match($gestion) {
        'usuarios'=>['t.id,t.nombre,t.correo,t.rol,t.activo',"usuarios t WHERE t.rol IN ('estudiante','supervisor')",
            '(t.nombre LIKE ? OR t.correo LIKE ?)','t.activo DESC,t.nombre,t.id'],
        'empresas'=>['t.id,t.razon_social,t.ruc,t.direccion,t.telefono_contacto,t.correo_contacto,t.activo,
            (SELECT COUNT(*) FROM convenios c WHERE c.empresa_id=t.id) AS cantidad','empresas t WHERE 1=1',
            '(t.razon_social LIKE ? OR t.ruc LIKE ?)','t.activo DESC,t.razon_social,t.id'],
        'convenios'=>["t.id,t.codigo,t.empresa_id,t.fecha_inicio,t.fecha_fin,t.firmado,e.razon_social,e.activo,$hayPdf AS pdf",
            'convenios t JOIN empresas e ON e.id=t.empresa_id WHERE 1=1',
            '(t.codigo LIKE ? OR e.razon_social LIKE ?)','t.fecha_fin DESC,t.id DESC']
    };
    if ($edicion) {
        $registro = consultaFlujo($db,"SELECT $campos FROM $origen AND t.id=?",[$edicion])->fetch();
        if (!$registro) {
            echo '<p class="error">Registro no disponible.</p><a href="'.$inicioGestion.'">Volver al listado</a>';
            return;
        }
    }
    if ($acuerdos && $formulario && !$edicion) {
        $opcionesEmpresa = $db->query('SELECT id,razon_social,ruc FROM empresas WHERE activo=1 ORDER BY razon_social')->fetchAll();
    }
    $args=[];
    if ($busqueda!=='') {
        $origen.=" AND $criterio";
        $args=["%$busqueda%","%$busqueda%"];
    }
    $total=(int)consultaFlujo($db,"SELECT COUNT(*) FROM $origen",$args)->fetchColumn();
    $paginas=max(1,(int)ceil($total/12));
    $pagina=min($pagina,$paginas);
    $offset=($pagina-1)*12;
    $filas=consultaFlujo($db,"SELECT $campos FROM $origen ORDER BY $orden LIMIT 12 OFFSET $offset",$args)->fetchAll();
} catch (PDOException $ex) {
    error_log('SGPP gestión '.$ex->getCode());
    echo '<p class="error">No se pudo consultar el directorio. Revisa la conexión y el esquema de gestión de Jefatura.</p>';
    return;
}
$valor=static fn(string $k):string => e($error!=='' && campoFlujo('operacion')==='guardar'
    ? campoFlujo($k) : (string)($registro[$k]??''));
?>
<div class="gestion">
<header class="gestion-titulo">
    <div><span>Jefatura de prácticas</span><h1><?= GESTIONES[$gestion] ?></h1><p><?= e($ayuda) ?></p></div>
    <a href="<?= $inicioGestion ?><?= $formulario?'':'&amp;nuevo=1' ?>"><?= $formulario?'Volver al listado':'+ '.$nuevo ?></a>
</header>
<?php if ($mensaje!==''): ?><p class="director-exito" role="status"><?= e($mensaje) ?></p><?php endif; ?>
<?php if ($error!==''): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($acuerdos && !$conPdf): ?>
    <p class="flujo-observacion">Para adjuntar archivos PDF, importa gestion_jefatura.sql en la base sgpp.</p>
<?php endif; ?>
<?php if ($formulario): ?>
<section class="director-panel">
    <h2><?= $edicion?'Editar '.($cuentas?'usuario':($entidades?'empresa':'convenio')):$nuevo ?></h2>
    <?php if ($acuerdos && !$edicion && !$opcionesEmpresa): ?>
        <p>Necesitas una empresa activa para registrar un convenio.</p>
        <div class="director-acciones"><a href="?gestion=empresas&amp;nuevo=1">Registrar empresa</a></div>
    <?php else: ?>
    <form class="gestion-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <input type="hidden" name="accion" value="gestion">
        <input type="hidden" name="operacion" value="guardar">
        <input type="hidden" name="id" value="<?= $edicion ?>">
        <?php if ($cuentas): ?>
            <label>Nombre completo<input name="nombre" maxlength="150" value="<?= $valor('nombre') ?>" required></label>
            <label>Correo institucional<input type="email" name="correo" autocomplete="off" placeholder="usuario@undac.edu.pe" maxlength="254" value="<?= $valor('correo') ?>" required></label>
            <?php if (!$edicion): ?>
                <label class="ancho">Rol<select name="rol" required><option value="">Seleccionar</option>
                    <?php foreach (['estudiante','supervisor'] as $tipo): ?>
                        <option value="<?= $tipo ?>" <?= $valor('rol')===$tipo?'selected':'' ?>><?= e(ROLES[$tipo]) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Contraseña inicial<input type="password" name="clave" minlength="12" autocomplete="new-password" required></label>
                <label>Confirmar contraseña<input type="password" name="confirmar" minlength="12" autocomplete="new-password" required></label>
                <small class="ancho">Usa al menos 12 caracteres. Entrega la clave de forma privada.</small>
            <?php else: ?>
                <p>Rol asignado · <?= e(ROLES[$registro['rol']]) ?></p>
            <?php endif; ?>
        <?php elseif ($entidades): ?>
            <label>Razón social<input name="razon_social" maxlength="180" value="<?= $valor('razon_social') ?>" required></label>
            <label>RUC (opcional)<input name="ruc" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" placeholder="11 dígitos" value="<?= $valor('ruc') ?>"></label>
            <label>Correo de contacto (opcional)<input name="correo_contacto" type="email" maxlength="254" value="<?= $valor('correo_contacto') ?>"></label>
            <label>Teléfono (opcional)<input name="telefono_contacto" type="tel" maxlength="32" value="<?= $valor('telefono_contacto') ?>"></label>
            <label class="ancho">Dirección (opcional)<input name="direccion" maxlength="255" value="<?= $valor('direccion') ?>"></label>
        <?php else: ?>
            <?php if ($edicion): ?>
                <label>Empresa<input readonly value="<?= e($registro['razon_social']) ?>"></label>
                <input type="hidden" name="empresa_id" value="<?= (int)$registro['empresa_id'] ?>">
            <?php else: ?>
                <label>Empresa<select name="empresa_id" required><option value="">Seleccionar</option>
                <?php foreach ($opcionesEmpresa as $empresa): ?>
                    <option value="<?= (int)$empresa['id'] ?>" <?= $valor('empresa_id')===(string)$empresa['id']?'selected':'' ?>><?= e($empresa['razon_social'].($empresa['ruc']?' · '.$empresa['ruc']:'')) ?></option>
                <?php endforeach; ?>
                </select></label>
            <?php endif; ?>
            <label>Código del convenio<input name="codigo" maxlength="64" value="<?= $valor('codigo') ?>" required></label>
            <label>Inicio de vigencia<input type="date" name="fecha_inicio" value="<?= $valor('fecha_inicio') ?>" required></label>
            <label>Fin de vigencia<input type="date" name="fecha_fin" value="<?= $valor('fecha_fin') ?>" required></label>
            <?php if ($conPdf): ?>
                <label><?= !empty($registro['pdf'])?'Reemplazar PDF':'Adjuntar PDF' ?> (opcional, hasta 2 MB)<input type="file" name="pdf" accept="application/pdf"></label>
            <?php endif; ?>
            <label class="director-confirmacion"><input type="checkbox" name="firmado" value="1" <?= $valor('firmado')==='1'?'checked':'' ?>>Convenio firmado</label>
        <?php endif; ?>
        <div class="director-acciones"><button><?= $edicion?'Guardar cambios':'Guardar registro' ?></button><a href="<?= $inicioGestion ?>">Cancelar</a></div>
    </form>
    <?php endif; ?>
</section>
<?php else: ?>
<section class="director-panel">
    <form method="get" class="gestion-filtro" role="search">
        <input type="hidden" name="gestion" value="<?= $gestion ?>">
        <input type="search" name="q" placeholder="<?= e($buscar) ?>" aria-label="<?= e($buscar) ?>" maxlength="100" value="<?= e($busqueda) ?>">
        <div class="director-acciones"><button>Buscar</button><?php if ($busqueda!==''): ?><a href="<?= $inicioGestion ?>">Limpiar</a><?php endif; ?></div>
    </form>
    <p class="director-resultados"><?= $total ?> <?= $total===1?'registro':'registros' ?></p>
    <?php if (!$filas): ?>
        <p class="director-vacio"><?= $busqueda!==''?'No hay coincidencias. Prueba con otro término.':'Todavía no hay registros en esta sección.' ?></p>
    <?php else: ?>
    <ul class="gestion-lista">
    <?php foreach ($filas as $fila):
        $idFila=(int)$fila['id'];
        [$estadoFila,$tono]=$acuerdos?$estadoConvenio($fila):($fila['activo']?['Activo','activo']:['Inactivo','inactivo']);
    ?>
        <li>
            <div class="gestion-info">
                <?php if ($cuentas): ?>
                    <strong><?= e($fila['nombre']) ?></strong>
                    <span><?= e(ROLES[$fila['rol']]) ?> · <?= e($fila['correo']) ?></span>
                <?php elseif ($entidades): ?>
                    <strong><?= e($fila['razon_social']) ?></strong>
                    <span><?= $fila['ruc']?'RUC '.e($fila['ruc']):'Sin RUC' ?> · Convenios registrados · <?= (int)$fila['cantidad'] ?></span>
                    <span><?= e(implode(' · ',array_filter([$fila['correo_contacto'],$fila['telefono_contacto'],$fila['direccion']]))) ?></span>
                <?php else: ?>
                    <strong><?= e($fila['codigo']) ?> · <?= e($fila['razon_social']) ?></strong>
                    <span><?= date('d/m/Y',strtotime($fila['fecha_inicio'])) ?> al <?= date('d/m/Y',strtotime($fila['fecha_fin'])) ?><?= $fila['activo']?'':' · Empresa inactiva' ?></span>
                <?php endif; ?>
            </div>
            <span class="gestion-estado <?= $tono ?>"><?= $estadoFila ?></span>
            <div class="gestion-opciones">
                <?php if (!empty($fila['pdf'])): ?><a href="<?= $inicioGestion ?>&amp;pdf=<?= $idFila ?>">Descargar PDF</a><?php endif; ?>
                <a href="<?= $inicioGestion ?>&amp;editar=<?= $idFila ?>">Editar</a>
                <?php if (!$acuerdos): ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <input type="hidden" name="accion" value="gestion">
                    <input type="hidden" name="id" value="<?= $idFila ?>">
                    <button name="operacion" value="<?= $fila['activo']?'desactivar':'activar' ?>"><?= $fila['activo']?'Desactivar':'Reactivar' ?></button>
                </form>
                <?php endif; ?>
            </div>
        </li>
    <?php endforeach; ?>
    </ul>
    <?php if ($paginas>1): ?>
        <nav class="director-acciones" aria-label="Páginas del directorio">
            <?php if ($pagina>1): ?><a href="<?= $inicioGestion ?>&amp;q=<?= urlencode($busqueda) ?>&amp;pagina=<?= $pagina-1 ?>">Anterior</a><?php endif; ?>
            <span><?= $pagina ?> de <?= $paginas ?></span>
            <?php if ($pagina<$paginas): ?><a href="<?= $inicioGestion ?>&amp;q=<?= urlencode($busqueda) ?>&amp;pagina=<?= $pagina+1 ?>">Siguiente</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>
</div>
