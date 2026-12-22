<?php
/* Crear y editar contenido (evento, exposición, noticia, educación) con fotos y flujo editorial. */
require __DIR__ . '/_base.php';
require __DIR__ . '/_contenidos.php';
require_once dirname(__DIR__) . '/agendar/api/_archivo.php';
$u = requiere_login();
$pdo = db();
header('Cache-Control: private, no-store');
$recuperada = null;
$tokenRecuperar = (string)($_GET['recuperar'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'GET' && contenido_token_copia($tokenRecuperar)) {
    $q = $pdo->prepare("SELECT * FROM contenido_autoguardados WHERE usuario_id=? AND token=? AND consumido=0");
    $q->execute([$u['id'],$tokenRecuperar]); $recuperada = $q->fetch() ?: null;
    if (!$recuperada) { aviso('La copia ya no está disponible.','error'); redirigir('contenidos.php'); }
}
$tokenCopia = $recuperada['token'] ?? (string)($_POST['autoguardado_token'] ?? '');
if (!contenido_token_copia($tokenCopia)) $tokenCopia = bin2hex(random_bytes(16));
$tokenLimpiar = $_SESSION['copia_guardada'] ?? ''; unset($_SESSION['copia_guardada']);

$id = (int)($recuperada['contenido_id'] ?? $_GET['id'] ?? $_POST['id'] ?? 0);
$c = null;
if ($id) {
    $st = $pdo->prepare("SELECT * FROM contenidos WHERE id = ?");
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) { aviso('Ese contenido no existe.', 'error'); redirigir('contenidos.php'); }
}
$tipo = $c['tipo'] ?? (string)($recuperada['tipo'] ?? $_GET['tipo'] ?? $_POST['tipo'] ?? 'evento');
if (!isset(MODULOS[$tipo])) redirigir('contenidos.php');
$mod = MODULOS[$tipo];
$datos = $c ? (json_decode($c['datos'], true) ?: []) : [];
$asiFue = $tipo === 'evento' && (($recuperada['vista'] ?? $_GET['vista'] ?? $_POST['vista'] ?? '') === 'asi-fue' || (!empty($datos['dia']) && $datos['dia'] < date('Y-m-d')));
$vistaQuery = $asiFue ? '&vista=asi-fue' : '';
if ($asiFue) {
    $mod['nombre'] = 'Así fue';
    $mod['singular'] = 'actividad realizada';
    $mod['nuevo'] = 'Nueva actividad realizada';
}
$galeria = $c ? (json_decode($c['galeria'], true) ?: []) : [];
$publicado = ($c['estado'] ?? '') === 'publicado';
$soloLectura = $publicado && !puede_publicar();
$errores = [];
$versionActual = $c ? contenido_version_token($c) : '';
if ($c && !empty($c['eliminado_en'])) {
    if (!puede_publicar()) { http_response_code(403); exit('Acceso no autorizado.'); }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verificar_csrf();
        if (($_POST['accion'] ?? '') !== 'recuperar_papelera') { http_response_code(403); exit('Acción no autorizada.'); }
        try {
            $pdo->beginTransaction();
            $q=$pdo->prepare("SELECT * FROM contenidos WHERE id=? FOR UPDATE"); $q->execute([$id]); $actual=$q->fetch();
            if (!$actual || empty($actual['eliminado_en'])) throw new DomainException('El contenido ya fue recuperado.');
            $pdo->prepare("UPDATE contenidos SET estado='borrador',eliminado_en=NULL,eliminado_por=NULL,publicado=NULL,actualizado=NOW(),actualizado_por=? WHERE id=?")->execute([$u['id'],$id]);
            contenido_versionar($pdo,$id,'Recuperado de papelera',$u);
            hist_contenido($id,'recuperado de papelera','',$u);
            $pdo->commit(); aviso('Recuperado como borrador. No se publicó.');
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); aviso('No se pudo recuperar.','error'); }
        redirigir("editar.php?id={$id}");
    }
    cabecera('Papelera',"mod-{$tipo}");
    ?>
    <p class="mini"><a href="contenidos.php?tipo=<?= h($tipo.$vistaQuery) ?>&amp;estado=papelera">← Papelera</a></p>
    <div class="panel"><h1><?= h($c['titulo']) ?></h1><p>En papelera desde <?= h(date('d-m-Y H:i',strtotime($c['eliminado_en']))) ?>. El contenido y sus vínculos se conservan.</p>
    <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btnred" name="accion" value="recuperar_papelera">Recuperar como borrador</button></form></div>
    <?php pie(); exit;
}
if ($recuperada && !contenido_copia_permitida($c,$id,$recuperada['tipo'],puede_publicar())) {
    aviso('No tienes permiso para recuperar esta copia en su sección actual.','error'); redirigir('contenidos.php');
}


// Responsable privado del evento. Sin datos propios, rescata solo una relación explícita.
function responsable_evento(PDO $pdo, int $id, int $carpetaId = 0): array {
    $vacio = ['nombre'=>'','email'=>'','organizacion'=>'','origen'=>''];
    if (!$id) return $vacio;
    $st = $pdo->prepare("SELECT nombre,email,organizacion FROM evento_responsable WHERE contenido_id=?");
    $st->execute([$id]); $propio = $st->fetch();
    if ($propio) return array_merge($propio, ['origen'=>'Responsable del evento']);
    $sql = "SELECT COALESCE(NULLIF(s.nombre,''),NULLIF(a.contacto,'Organización'),'') nombre, COALESCE(NULLIF(s.email,''),a.email,'') email,a.organizacion,a.solicitud_id FROM evento_material em JOIN archivo_carpetas a ON a.id=em.carpeta_id LEFT JOIN agenda_solicitudes s ON s.id=a.solicitud_id WHERE em.contenido_id=?";
    $params = [$id];
    if ($carpetaId) { $sql .= " AND a.id=?"; $params[] = $carpetaId; }
    $st = $pdo->prepare($sql . " LIMIT 2"); $st->execute($params); $filas = $st->fetchAll();
    if (count($filas) !== 1) return $vacio;
    $r = $filas[0];
    return ['nombre'=>$r['nombre'],'email'=>$r['email'],'organizacion'=>$r['organizacion'],'origen'=>$r['solicitud_id'] ? 'Solicitud vinculada' : 'Carpeta vinculada'];
}
function guardar_responsable_evento(PDO $pdo, int $id, array $r): void {
    $pdo->prepare("INSERT INTO evento_responsable (contenido_id,nombre,email,organizacion) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre),email=VALUES(email),organizacion=VALUES(organizacion)")
        ->execute([$id,$r['nombre'],$r['email'],$r['organizacion']]);
}
function leer_responsable_evento(array $post): array {
    return ['nombre'=>limpiar((string)($post['responsable_nombre'] ?? ''),120),
        'email'=>mb_strtolower(limpiar((string)($post['responsable_email'] ?? ''),160)),
        'organizacion'=>limpiar((string)($post['responsable_org'] ?? ''),160)];
}
$responsable = $tipo === 'evento' && puede_publicar() ? responsable_evento($pdo,$id) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = isset($_POST['version_restaurar']) ? 'restaurar_version' : (string)($_POST['accion'] ?? 'borrador');

    if ($accion === 'guardar_responsable') {
        if (!$id || !$c || $tipo !== 'evento' || !puede_publicar()) { http_response_code(403); exit('Acceso no autorizado.'); }
        $r = leer_responsable_evento($_POST);
        if ($r['email'] !== '' && !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) aviso('Introduce un correo válido.', 'error');
        else {
            guardar_responsable_evento($pdo,$id,$r);
            aviso('Responsable del evento guardado. Se utilizará en la gestión de material.');
        }
        redirigir("editar.php?id={$id}{$vistaQuery}&material=1#material-recibido");
    }

    // Operaciones de material independientes del formulario de edición editorial.
    if (in_array($accion, ['crear_material', 'enviar_material'], true)) {
        if (!$id || !$c || $tipo !== 'evento' || !puede_publicar()) { http_response_code(403); exit('Acceso no autorizado.'); }
        $volverMaterial = "editar.php?id={$id}{$vistaQuery}&material=1#material-recibido";
        $email = mb_strtolower(limpiar((string)($_POST['material_email'] ?? ''), 160));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            aviso('Introduce un correo válido o déjalo vacío para compartir por WhatsApp.', 'error');
            redirigir($volverMaterial);
        }
        if ($accion === 'crear_material') {
            $contacto = limpiar((string)($_POST['material_contacto'] ?? ''), 120);
            $org = limpiar((string)($_POST['material_org'] ?? ''), 160);
            $nueva = null;
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare("SELECT * FROM contenidos WHERE id=? AND tipo='evento' FOR UPDATE");
                $st->execute([$id]); $evento = $st->fetch();
                if (!$evento || $evento['estado'] === 'archivado') throw new DomainException('El evento no está disponible.');
                $st = $pdo->prepare("SELECT carpeta_id FROM evento_material WHERE contenido_id=? LIMIT 1");
                $st->execute([$id]);
                if ($st->fetchColumn()) throw new DomainException('Ya existe una carpeta vinculada. Usa su enlace.');
                $dEvento = json_decode($evento['datos'], true) ?: [];
                $fecha = (string)($dEvento['dia'] ?? '');
                if (!fecha_valida($fecha)) throw new DomainException('Guarda primero la fecha del evento.');
                $r = responsable_evento($pdo,$id);
                // El registro guardado tiene prioridad; si no existe se toma lo indicado en la creación.
                if ($r['origen'] === '') {
                    $r = ['nombre'=>$contacto,'email'=>$email,'organizacion'=>$org];
                    if ($contacto !== '' || $email !== '' || $org !== '') guardar_responsable_evento($pdo,$id,$r);
                }
                $nueva = archivo_crear($evento['titulo'], $fecha, $r['nombre'] ?: 'Organización', $r['email'], $r['organizacion'], null, (int)$u['id']);
                $pdo->prepare("INSERT INTO evento_material (carpeta_id, contenido_id) VALUES (?, ?)")->execute([(int)$nueva['id'], $id]);
                $pdo->commit();
                aviso('Carpeta creada y vinculada. Ya puedes copiar o compartir su enlace.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($nueva && !empty($nueva['carpeta'])) archivo_borrar_carpeta_fisica($nueva['carpeta']);
                if (!($e instanceof DomainException)) error_log('material-evento: ' . get_class($e));
                aviso($e instanceof DomainException ? $e->getMessage() : 'No se pudo crear la carpeta.', 'error');
            }
        } else {
            $cid = (int)($_POST['carpeta_id'] ?? 0);
            $st = $pdo->prepare("SELECT a.* FROM evento_material em JOIN archivo_carpetas a ON a.id=em.carpeta_id WHERE em.contenido_id=? AND em.carpeta_id=?");
            $st->execute([$id,$cid]); $carpeta = $st->fetch();
            if (!$carpeta || $carpeta['estado'] !== 'abierta' || $email === '') {
                aviso('Se necesita una carpeta abierta vinculada y un correo válido.', 'error');
            } else {
                $r = responsable_evento($pdo,$id,$cid);
                $nombreContacto = $r['nombre'] ?: $carpeta['contacto'];
                $pdo->prepare("UPDATE archivo_carpetas SET contacto=?,email=? WHERE id=?")->execute([$nombreContacto,$email,$cid]);
                $carpeta['contacto'] = $nombreContacto;
                $carpeta['email'] = $email;
                $ok = archivo_enviar_enlace($carpeta);
                aviso($ok ? 'Correo enviado con el enlace de carga.' : 'No se pudo enviar el correo. Puedes copiar el enlace.', $ok ? 'ok' : 'error');
            }
        }
        redirigir($volverMaterial);
    }

    if ($accion === 'vincular_material' || $accion === 'desvincular_material') {
        if (!$id || !$c || $tipo !== 'evento' || !puede_publicar()) { http_response_code(403); exit('Acceso no autorizado.'); }
        $cid = (int)($_POST['carpeta_id'] ?? 0);
        if ($accion === 'vincular_material') {
            if (!archivo_carpeta($cid)) { aviso('No se encontró la carpeta.', 'error'); }
            else {
                try {
                    $pdo->beginTransaction();
                    $pdo->prepare("DELETE em FROM evento_material em LEFT JOIN contenidos co ON co.id=em.contenido_id AND co.tipo='evento' WHERE em.carpeta_id=? AND co.id IS NULL")->execute([$cid]);
                    $pdo->prepare("INSERT INTO evento_material (carpeta_id, contenido_id) VALUES (?, ?)")->execute([$cid,$id]);
                    if (evento_vinculado_interno($pdo, $id) && $c['estado'] === 'publicado') {
                        $pdo->rollBack();
                        aviso('Retira primero la publicación del sitio para vincular una solicitud interna.', 'error');
                        redirigir("editar.php?id={$id}{$vistaQuery}");
                    }
                    $pdo->commit();
                    aviso('Material vinculado a esta actividad.');
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    if ((string)$e->getCode() !== '23000') throw $e;
                    aviso('Esta carpeta ya está vinculada a una actividad. No se ha movido ni duplicado material.', 'error');
                }
            }
        } else {
            $pdo->prepare("DELETE FROM evento_material WHERE carpeta_id = ? AND contenido_id = ?")->execute([$cid,$id]);
            aviso('Vínculo retirado. Los archivos y el enlace original se conservan.');
        }
        redirigir("editar.php?id={$id}{$vistaQuery}&material=1#material-recibido");
    }

    // Operaciones sobre la versión guardada, con permisos de editor/administrador.
    if ($c && in_array($accion, ['mover', 'eliminar'], true)) {
        if (!puede_publicar()) { aviso('Tu rol no permite esta acción.', 'error'); redirigir("editar.php?id={$id}"); }
        if ((string)($_POST['version_guardada'] ?? '') !== $c['actualizado']) { aviso('El contenido cambió. Revisa la versión actual antes de continuar.', 'error'); redirigir("editar.php?id={$id}"); }
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT * FROM contenidos WHERE id = ? FOR UPDATE");
            $st->execute([$id]); $actual = $st->fetch();
            if (!$actual || !empty($actual['eliminado_en']) || !hash_equals(contenido_version_token($actual),(string)($_POST['version_edicion'] ?? '')) || $actual['tipo'] !== $c['tipo']) throw new DomainException('El contenido cambió o ya no existe.');
            if ($accion === 'eliminar') {
                eliminar_contenido_editorial($pdo, $actual, $u);
                $pdo->commit();
                aviso('Contenido enviado a la papelera. Se puede recuperar como borrador.');
                redirigir("contenidos.php?tipo={$tipo}{$vistaQuery}&estado=papelera");
            }
            if ($actual['estado'] === 'archivado') throw new DomainException('Restaura el contenido antes de cambiarlo de sección.');
            $seleccion = (string)($_POST['nuevo_tipo'] ?? '');
            $vistaDestino = in_array($seleccion, ['asi-fue', 'agenda'], true) ? $seleccion : '';
            $nuevoTipo = $vistaDestino !== '' ? 'evento' : $seleccion;
            // El formulario exige una fecha real de realización; no se infiere de una noticia.
            $camposMover = $vistaDestino !== '' ? ['dia' => (string)($_POST['fecha_mover'] ?? '')] : [];
            mover_contenido_editorial($pdo, $actual, $nuevoTipo, $camposMover, $u, $vistaDestino);
            $pdo->commit();
            $nombreDestino = $vistaDestino === 'asi-fue' ? 'Así fue' : ($vistaDestino === 'agenda' ? 'Agenda y próximas actividades' : MODULOS[$nuevoTipo]['nombre']);
            aviso('Contenido movido a ' . $nombreDestino . ' como borrador. Revisa los campos y vuelve a publicarlo.');
            redirigir("editar.php?id={$id}" . ($vistaDestino === 'asi-fue' ? '&vista=asi-fue' : ''));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (!($e instanceof DomainException)) error_log('contenido-operacion: ' . get_class($e));
            aviso($e instanceof DomainException ? $e->getMessage() : 'No se pudo completar la operación.', 'error');
            redirigir("editar.php?id={$id}");
        }
    }

    // Cambios de estado y restauración: se conserva también la versión reemplazada.
    if ($c && in_array($accion, ['despublicar','archivar','restaurar','restaurar_version'],true)) {
        if (($accion !== 'restaurar_version' && !puede_publicar()) || $soloLectura) { http_response_code(403); exit('Acceso no autorizado.'); }
        try {
            $pdo->beginTransaction();
            $q=$pdo->prepare("SELECT * FROM contenidos WHERE id=? FOR UPDATE"); $q->execute([$id]); $actual=$q->fetch();
            if (!$actual || !empty($actual['eliminado_en']) || !hash_equals(contenido_version_token($actual),(string)($_POST['version_edicion'] ?? ''))) throw new DomainException('El contenido cambió. Revisa la versión actual.');
            if ($actual['estado']==='publicado' && !puede_publicar()) throw new DomainException('Tu rol no permite esta acción.');
            if ($accion === 'restaurar_version') {
                contenido_restaurar_version($pdo,$actual,(int)$_POST['version_restaurar'],$u);
                aviso('Versión restaurada como borrador. No se publicó.');
            } else {
                contenido_versionar($pdo,$id,'Antes de cambiar estado',$u);
                $nuevo = ['despublicar'=>'borrador','archivar'=>'archivado','restaurar'=>'borrador'][$accion];
                $pdo->prepare("UPDATE contenidos SET estado=?,actualizado=NOW(),actualizado_por=? WHERE id=?")->execute([$nuevo,$u['id'],$id]);
                contenido_versionar($pdo,$id,'Cambio de estado',$u);
                hist_contenido($id,$accion);
                aviso('Estado actualizado.');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            aviso($e instanceof DomainException ? $e->getMessage() : 'No se pudo completar la operación.','error');
        }
        redirigir("editar.php?id={$id}");
    }
    if ($soloLectura) { aviso('Este contenido está publicado: solo un editor o administrador puede modificarlo.', 'error'); redirigir("editar.php?id={$id}"); }

    // Campos
    $titulo = limpiar((string)($_POST['titulo'] ?? ''), 200);
    $cuerpo = limpiar((string)($_POST['cuerpo'] ?? ''), 60000);
    $destino = match ($accion) { 'publicar' => 'publicado', 'revision' => 'revision', default => ($publicado ? 'publicado' : 'borrador') };
    if ($destino === 'publicado' && !puede_publicar()) $destino = 'revision';
    [$nuevos, $errores] = validar_contenido_editorial($tipo, $titulo, $_POST['d'] ?? [], $destino);
    if ($tipo === 'evento' && !$id && puede_publicar()) {
        $responsable = leer_responsable_evento($_POST);
        if ($responsable['email'] !== '' && !filter_var($responsable['email'], FILTER_VALIDATE_EMAIL)) $errores[] = 'El correo del responsable no es válido.';
    }
    if ($asiFue && (empty($nuevos['dia']) || $nuevos['dia'] >= date('Y-m-d'))) {
        $errores[] = 'Para «Así fue», indica una fecha anterior a hoy.';
    }

    // Fotos: principal y galería (existentes elegidas + nuevas subidas)
    $imagenId = (int)($_POST['imagen_id'] ?? 0) ?: null;
    if ($imagenId && !medio($imagenId)) $imagenId = null;
    if (!empty($_FILES['imagen_nueva']['name'])) {
        $r = guardar_imagen($_FILES['imagen_nueva'], $titulo);
        if (is_int($r)) $imagenId = $r; else $errores[] = "Foto principal: {$r}";
    }
    // Variantes opcionales independientes; no se agregan a la galería.
    foreach (['miniatura_id' => 'Miniatura', 'portada_id' => 'Portada', 'franja_id' => 'Franja panorámica'] as $claveFoto => $labelFoto) {
        $mid = (int)($_POST[$claveFoto] ?? 0) ?: null;
        if ($mid && !medio($mid)) { $errores[] = "$labelFoto: imagen no encontrada."; $mid = null; }
        if (!empty($_FILES[$claveFoto . '_nueva']['name'])) {
            $r = guardar_imagen($_FILES[$claveFoto . '_nueva'], $titulo);
            if (is_int($r)) $mid = $r; else $errores[] = "$labelFoto: $r";
        }
        $nuevos[$claveFoto] = $mid;
    }
    foreach (['franja_x', 'franja_y'] as $k) $nuevos[$k] = max(0, min(100, (int)($_POST[$k] ?? 50)));
    $gal = array_values(array_filter(array_map('intval', explode(',', (string)($_POST['galeria'] ?? ''))), fn($x) => $x && medio($x)));
    if (!empty($_FILES['galeria_nuevas']['name'][0])) {
        foreach ($_FILES['galeria_nuevas']['name'] as $i => $n) {
            if ($n === '') continue;
            $f = ['name' => $n, 'tmp_name' => $_FILES['galeria_nuevas']['tmp_name'][$i], 'error' => $_FILES['galeria_nuevas']['error'][$i], 'size' => $_FILES['galeria_nuevas']['size'][$i]];
            $r = guardar_imagen($f, $titulo);
            if (is_int($r)) $gal[] = $r; else $errores[] = "Galería ({$n}): {$r}";
        }
    }
    $gal = array_slice(array_values(array_unique($gal)), 0, 40);
    if ($tipo === 'evento') {
        $elegidas = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['portada_fotos'] ?? ''))))));
        $permitidas = array_merge($imagenId ? [$imagenId] : [], $gal);
        $nuevos['portada_fotos'] = array_slice(array_values(array_intersect($elegidas, $permitidas)), 0, 3);
        if (count($elegidas) > 3) $errores[] = 'Selecciona como máximo tres fotos de portada.';
    }

    if ($destino === 'publicado' && evento_vinculado_interno($pdo, $id)) {
        $errores[] = 'Esta publicación está vinculada a una solicitud interna. Desmarca Evento interno antes de publicarla.';
    }
    if (!$errores) {
        try {
            $pdo->beginTransaction();
            if ($id) {
                $q=$pdo->prepare("SELECT * FROM contenidos WHERE id=? FOR UPDATE"); $q->execute([$id]); $actual=$q->fetch();
                if (!$actual || !contenido_copia_permitida($actual,$id,$tipo,puede_publicar()) || !hash_equals(contenido_version_token($actual),(string)($_POST['version_edicion'] ?? ''))) {
                    throw new DomainException('Otra edición cambió la publicación. Tu copia se conserva; vuelve al listado y recupera tus cambios para revisarlos.');
                }
            }
            $nuevoEvento = !$id && $tipo === 'evento' && puede_publicar();
            $id = guardar_contenido_editorial($pdo, $tipo, $titulo, $cuerpo, $nuevos, $imagenId, $gal, $destino, $u, $id);
            if ($nuevoEvento && ($responsable['nombre'] !== '' || $responsable['email'] !== '' || $responsable['organizacion'] !== '')) guardar_responsable_evento($pdo,$id,$responsable);
            contenido_copia_consumir($pdo,(int)$u['id'],$tokenCopia,$tipo);
            $pdo->commit();
            $_SESSION['copia_guardada']=$tokenCopia;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errores[] = $e instanceof DomainException ? $e->getMessage() : 'No se pudo guardar. Conserva esta página y vuelve a intentarlo.';
            $id = (int)($_POST['id'] ?? 0);
            $versionActual = (string)($_POST['version_edicion'] ?? '');
        }
    }
    if ($errores) {
        // Conserva lo escrito para corregir
        $versionActual = (string)($_POST['version_edicion'] ?? '');
        $datos = $nuevos; $galeria = $gal;
        $c = array_merge($c ?? [], ['titulo' => $titulo, 'cuerpo' => $cuerpo, 'imagen_id' => $imagenId, 'estado' => $c['estado'] ?? 'borrador']);
    } else {
        if ($destino === 'revision') {
            enviar_correo(AVISO_EMAIL, "Contenido para revisar: {$titulo}",
                "{$u['nombre']} envió a revisión un(a) {$mod['singular']}: «{$titulo}».\n\nRevísalo y publícalo en: " . url_base() . "/socio/editar.php?id={$id}\n");
        }
        aviso(match ($destino) {
            'publicado' => 'Guardado y publicado: ya se ve en el sitio.',
            'revision' => 'Enviado a revisión. Un editor lo publicará.',
            default => 'Borrador guardado. Aún no se ve en el sitio.',
        });
        redirigir("editar.php?id={$id}");
    }
}

if ($recuperada) {
    $p = contenido_copia_campos($tipo,json_decode($recuperada['campos'],true) ?: []);
    foreach (MODULOS[$tipo]['campos'] as $k => $def) {
        $v = $p["d[$k]"] ?? '';
        $datos[$k] = $def[1] === 'check' ? $v==='1' : $v;
    }
    foreach (['miniatura_id','portada_id','franja_id','franja_x','franja_y'] as $k) if (isset($p[$k])) $datos[$k]=(int)$p[$k];
    $datos['portada_fotos']=array_values(array_filter(array_map('intval',explode(',',$p['portada_fotos'] ?? ''))));
    $galeria=array_values(array_filter(array_map('intval',explode(',',$p['galeria'] ?? ''))));
    $c=array_merge($c ?? [],['titulo'=>$p['titulo'] ?? '', 'cuerpo'=>$p['cuerpo'] ?? '', 'imagen_id'=>(int)($p['imagen_id'] ?? 0), 'estado'=>$c['estado'] ?? 'borrador']);
}
$versiones=[]; $hayVersionesAnteriores=false;
$paginaVersiones=max(1,min(10000,(int)($_GET['versiones_pagina'] ?? 1)));
if ($id && !$soloLectura) {
    $offset=($paginaVersiones-1)*50;
    $q=$pdo->prepare("SELECT id,instantanea,accion,autor,creada FROM contenido_versiones WHERE contenido_id=? ORDER BY id DESC LIMIT 51 OFFSET {$offset}");
    $q->execute([$id]); $versiones=$q->fetchAll();
    if (count($versiones)>50) { array_pop($versiones); $hayVersionesAnteriores=true; }
}
$img = medio((int)($c['imagen_id'] ?? 0));
$imgMini = medio((int)($datos['miniatura_id'] ?? 0));
$imgPortada = medio((int)($datos['portada_id'] ?? 0));
$imgFranja = medio((int)($datos['franja_id'] ?? 0));
$imgPrevia = $imgMini ?: ($img ?: $imgPortada);
$hist = [];
if ($id) { $q = $pdo->prepare("SELECT * FROM contenido_historial WHERE contenido_id = ? ORDER BY creada DESC, id DESC LIMIT 30"); $q->execute([$id]); $hist = $q->fetchAll(); }
$material = []; $disponibles = [];
if ($id && $tipo === 'evento') {
    $st = $pdo->prepare("SELECT a.id,a.nombre,a.fecha,a.estado,a.autoriza,a.email,a.token,(SELECT COUNT(*) FROM archivo_archivos x WHERE x.carpeta_id=a.id) n FROM evento_material em JOIN archivo_carpetas a ON a.id=em.carpeta_id WHERE em.contenido_id=? ORDER BY a.fecha DESC,a.id DESC");
    $st->execute([$id]); $material=$st->fetchAll();
    if (puede_publicar()) {
        $st=$pdo->query("SELECT a.id,a.nombre,a.fecha FROM archivo_carpetas a LEFT JOIN evento_material em ON em.carpeta_id=a.id LEFT JOIN contenidos co ON co.id=em.contenido_id AND co.tipo='evento' WHERE co.id IS NULL ORDER BY a.fecha DESC,a.id DESC LIMIT 500");
        $disponibles=$st->fetchAll();
    }
}
$slugActual = (string)($c['slug'] ?? '');
$urlPublica = match ($tipo) { 'evento' => "/actividad/{$slugActual}", 'exposicion' => "/exposicion/{$slugActual}", 'noticia' => "/noticia/{$slugActual}", default => "/educacion/{$slugActual}" };

cabecera(($id ? 'Editar ' : 'Nuevo: ') . $mod['singular'], $asiFue ? 'mod-asi-fue' : "mod-{$tipo}");
?>
<p class="mini"><a href="contenidos.php?tipo=<?= h($tipo . $vistaQuery) ?>">← <?= h($mod['nombre']) ?></a></p>
<div class="pageHeading">
  <div><div class="eyebrow"><?= h($mod['nombre']) ?></div><h1><?= $id ? h($c['titulo']) : h($mod['nuevo']) ?></h1>
  <?php if ($id): ?><p class="muted"><?= badge_contenido($c['estado']) ?> <?php if ($publicado): ?>· <a href="<?= h($urlPublica) ?>" target="_blank" rel="noopener">Ver en el sitio ↗</a><?php endif; ?></p><?php endif; ?></div>
</div>
<?php if ($errores): ?><div class="flash error" role="alert"><?= implode('<br>', array_map('h', $errores)) ?></div><?php endif; ?>
<?php if ($soloLectura): ?><div class="note" style="margin-bottom:16px">Este contenido está publicado. Tu rol puede verlo, pero solo un editor o administrador puede modificarlo.</div><?php endif; ?>

<?php if ($tipo === 'evento' && $id): ?>
<details class="panel material-panel" id="material-recibido" data-tour="ed-material" <?= ($_GET['material'] ?? '') === '1' ? 'open' : '' ?>>
  <summary class="material-summary">Material recibido <span class="material-count"><?= array_sum(array_column($material,'n')) ?> archivos</span></summary>
  <div class="material-body">
    <?php if (puede_publicar()): ?>
      <div class="material-contact">
        <span class="mini muted">Responsable</span>
        <strong><?= h($responsable['nombre'] ?: 'Sin asignar') ?></strong>
        <?php if ($responsable['email'] !== ''): ?><span class="mini muted"><?= h($responsable['email']) ?></span><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php foreach ($material as $m): ?>
      <div class="material-folder">
        <?php if (count($material)>1): ?><strong><?= h($m['nombre']) ?></strong><?php endif; ?>
        <div class="material-status mini muted"><?= (int)$m['n'] ?> archivos · <?= $m['autoriza'] ? 'Uso autorizado' : 'Autorización pendiente' ?><?= $m['estado'] !== 'abierta' ? ' · Carpeta cerrada' : '' ?></div>
        <a class="btn btnblack material-view" href="carpeta.php?id=<?= (int)$m['id'] ?>">Ver archivos</a>
        <?php if (puede_publicar() && $m['estado'] === 'abierta'):
            $enlaceMaterial = archivo_enlace($m);
            $rMaterial = responsable_evento($pdo,$id,(int)$m['id']);
            $correoMaterial = $rMaterial['email'] ?: $m['email'];
            $tieneCorreo = (bool)filter_var($correoMaterial,FILTER_VALIDATE_EMAIL);
        ?>
          <p class="mini muted material-share-title">Solicitar material · Compartir enlace</p>
          <div class="material-share">
            <button class="btn btnline" type="button" data-copiar-enlace="<?= h($enlaceMaterial) ?>">Copiar</button>
            <a class="btn btnline" href="<?= h('https://wa.me/?text=' . rawurlencode('Hola, te compartimos el enlace para subir el material de «'.$m['nombre'].'» al Centro Cultural Primero de Mayo: '.$enlaceMaterial)) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a>
            <?php if ($tieneCorreo): ?>
              <form method="post" onsubmit="return confirm('¿Enviar el enlace al correo indicado del responsable?')">
                <?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="carpeta_id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="material_email" value="<?= h($correoMaterial) ?>">
                <button class="btn btnline" name="accion" value="enviar_material" title="<?= h('Enviar a '.$correoMaterial) ?>">Correo</button>
              </form>
            <?php else: ?>
              <button class="btn btnline" type="button" onclick="document.getElementById('materialCorreo<?= (int)$m['id'] ?>').hidden=false;document.getElementById('materialEmail<?= (int)$m['id'] ?>').focus()">Correo</button>
            <?php endif; ?>
            <a class="btn btnline" href="material-pdf.php?evento=<?= $id ?>&amp;carpeta=<?= (int)$m['id'] ?>" title="Descargar PDF con enlace de carga">PDF</a>
          </div>
          <?php if (!$tieneCorreo): ?>
            <form id="materialCorreo<?= (int)$m['id'] ?>" method="post" class="material-email" hidden onsubmit="return confirm('¿Enviar el enlace al correo indicado?')">
              <?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="carpeta_id" value="<?= (int)$m['id'] ?>">
              <label class="label" for="materialEmail<?= (int)$m['id'] ?>">Correo de destino</label>
              <input class="field" id="materialEmail<?= (int)$m['id'] ?>" type="email" name="material_email" maxlength="160" required>
              <button class="btn btnred" name="accion" value="enviar_material">Enviar enlace</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$material): ?>
      <p class="mini muted">Sin carpeta de contenidos. Genera un enlace privado para recibir archivos.</p>
      <?php if (puede_publicar() && $c['estado'] !== 'archivado'): ?>
        <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn btnblack material-view" name="accion" value="crear_material">Generar enlace de carga</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
    <?php if (puede_publicar()): ?>
      <details class="material-settings">
        <summary>Configuración</summary>
        <form method="post" class="material-settings-form"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>">
          <strong>Responsable del evento</strong>
          <p class="mini muted">Datos privados. <?= $responsable['origen'] ? h('Origen: '.$responsable['origen'].'.') : 'Registra el contacto de la organización.' ?></p>
          <label class="label" for="responsableNombre">Nombre</label><input class="field" id="responsableNombre" name="responsable_nombre" maxlength="120" value="<?= h($responsable['nombre']) ?>">
          <label class="label" for="responsableEmail">Correo (opcional)</label><input class="field" id="responsableEmail" name="responsable_email" type="email" maxlength="160" value="<?= h($responsable['email']) ?>">
          <label class="label" for="responsableOrg">Organización (opcional)</label><input class="field" id="responsableOrg" name="responsable_org" maxlength="160" value="<?= h($responsable['organizacion']) ?>">
          <button class="btn btnline" name="accion" value="guardar_responsable">Guardar responsable</button>
        </form>
        <?php if ($disponibles): ?>
          <form method="post" class="material-settings-form"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>">
            <label class="label" for="carpetaMaterial">Vincular carpeta existente</label>
            <select class="field" id="carpetaMaterial" name="carpeta_id" required><option value="">Selecciona la carpeta…</option><?php foreach ($disponibles as $m): ?><option value="<?= (int)$m['id'] ?>"><?= h($m['fecha'].' · '.$m['nombre']) ?></option><?php endforeach; ?></select>
            <button class="btn btnline" name="accion" value="vincular_material">Vincular</button>
          </form>
        <?php endif; ?>
        <?php foreach ($material as $m): ?>
          <form method="post" class="material-settings-form" onsubmit="return confirm('¿Retirar solo el vínculo? Los archivos se conservan.')"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="carpeta_id" value="<?= (int)$m['id'] ?>">
            <?php if (count($material)>1): ?><span class="mini muted"><?= h($m['nombre']) ?></span><?php endif; ?>
            <button class="btn btnline" name="accion" value="desvincular_material">Desvincular carpeta</button>
          </form>
        <?php endforeach; ?>
        <p class="mini muted">El material es privado y no se publica automáticamente. Desvincular no elimina archivos.</p>
      </details>
    <?php endif; ?>
  </div>
</details>
<?php endif; ?>
<?php if (!$soloLectura): ?>
<div class="note" style="margin-bottom:12px" id="recuperacionEditor"
     data-usuario="<?= (int)$u['id'] ?>" data-token="<?= h($tokenCopia) ?>" data-limpiar="<?= h($tokenLimpiar) ?>" data-recuperada="<?= $recuperada ? '1':'0' ?>" data-reintentar="<?= $errores ? '1':'0' ?>">
  <strong>Autoguardado</strong> · <span id="estadoCopia" role="status"><?= $recuperada ? 'Copia recuperada. Revisa antes de guardar; no se modificó la publicación.' : 'Los cambios se respaldarán automáticamente.' ?></span>
  <div class="mini">Los archivos nuevos se conservan al guardar el formulario; las fotos ya cargadas en la biblioteca se incluyen en la copia.</div>
  <div id="copiasLocales"></div>
  <a class="mini" href="contenidos.php?tipo=<?= h($tipo.$vistaQuery) ?>#copias">Mis copias recuperables</a>
</div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="detalle" id="formEditar">
  <?= campo_csrf() ?><input type="hidden" name="autoguardado_token" value="<?= h($tokenCopia) ?>"><input type="hidden" name="version_edicion" value="<?= h($versionActual) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tipo" value="<?= h($tipo) ?>"><?php if ($asiFue): ?><input type="hidden" name="vista" value="asi-fue"><?php endif; ?>
  <fieldset class="acciones" <?= $soloLectura ? 'disabled' : '' ?> style="border:0;padding:0;margin:0;min-width:0">
    <div class="panel">
      <label class="label" for="titulo">Título *</label>
      <input class="field" id="titulo" name="titulo" required maxlength="200" value="<?= h($c['titulo'] ?? '') ?>">
      <p class="mini muted">Prefiere un título breve (idealmente hasta 75 caracteres). Las frases editoriales pueden ir en el subtítulo.</p>
      <div class="dos">
      <?php foreach ($mod['campos'] as $k => $def): [$label, $t, $req] = $def; $v = $datos[$k] ?? ''; $ancho = in_array($t, ['textarea', 'check'], true); ?>
        <div <?= $ancho ? 'style="grid-column:1/-1"' : '' ?>>
        <?php if ($t === 'check'): ?>
          <label class="check"><input type="checkbox" name="d[<?= $k ?>]" value="1" <?= $v ? 'checked' : '' ?>> <?= h($label) ?></label>
        <?php else: ?>
          <label class="label" for="f_<?= $k ?>"><?= h($label) ?><?= $req ? ' *' : '' ?></label>
          <?php if ($t === 'textarea'): ?><textarea class="field" id="f_<?= $k ?>" name="d[<?= $k ?>]" rows="3"><?= h($v) ?></textarea>
          <?php if ($tipo === 'educacion' && $k === 'fuente'): ?><p class="muted">Una referencia por línea. Para añadir un enlace, escribe «Nombre de la fuente | https://…».</p><?php endif; ?>
          <?php elseif ($t === 'select'): ?><select class="field" id="f_<?= $k ?>" name="d[<?= $k ?>]"><option value="">Selecciona…</option><?php foreach ($def[3] as $ok => $ot): ?><option value="<?= h($ok) ?>" <?= $ok === $v ? 'selected' : '' ?>><?= h($ot) ?></option><?php endforeach; ?></select>
          <?php else: ?><input class="field" id="f_<?= $k ?>" name="d[<?= $k ?>]" type="<?= $t ?>" value="<?= h($v) ?>"<?= $asiFue && $k === 'dia' ? ' max="' . h(date('Y-m-d', strtotime('-1 day'))) . '" required' : '' ?>><?php endif; ?>
        <?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
      <?php if ($tipo === 'evento' && !$id && puede_publicar()): ?>
        <details style="margin:12px 0"><summary style="cursor:pointer;font-weight:600">Responsable del evento (privado)</summary>
          <label class="label" for="nuevoResponsable">Nombre</label><input class="field" id="nuevoResponsable" name="responsable_nombre" maxlength="120" value="<?= h($responsable['nombre']) ?>">
          <label class="label" for="nuevoResponsableEmail">Correo (opcional)</label><input class="field" id="nuevoResponsableEmail" name="responsable_email" type="email" maxlength="160" value="<?= h($responsable['email']) ?>">
          <label class="label" for="nuevoResponsableOrg">Organización (opcional)</label><input class="field" id="nuevoResponsableOrg" name="responsable_org" maxlength="160" value="<?= h($responsable['organizacion']) ?>">
        </details>
      <?php endif; ?>
      <label class="label" for="cuerpo"><?= $asiFue ? 'Reseña de la actividad (página de detalle)' : 'Texto completo (página de detalle)' ?></label>
      <textarea class="field" id="cuerpo" name="cuerpo" rows="10" placeholder="Deja una línea en blanco entre párrafos."><?= h($c['cuerpo'] ?? '') ?></textarea>
      <div id="editorFormato" class="editor-formato" hidden>
        <div id="editorBarra" class="editor-barra" role="toolbar" aria-label="Formato del texto">
          <button type="button" data-cmd="formatBlock" data-val="p" title="Párrafo">Párrafo</button>
          <button type="button" data-cmd="formatBlock" data-val="h2" title="Título de sección">T1</button>
          <button type="button" data-cmd="formatBlock" data-val="h3" title="Subtítulo">T2</button>
          <span class="editor-sep" aria-hidden="true"></span>
          <button type="button" data-cmd="bold" data-toggle aria-pressed="false" title="Negrita" aria-label="Negrita"><b>B</b></button>
          <button type="button" data-cmd="italic" data-toggle aria-pressed="false" title="Cursiva" aria-label="Cursiva"><i>I</i></button>
          <button type="button" data-cmd="underline" data-toggle aria-pressed="false" title="Subrayar" aria-label="Subrayar"><u>U</u></button>
          <button type="button" data-cmd="foreColor" data-val="#e3000f" class="editor-rojo" title="Texto rojo" aria-label="Texto rojo">A</button>
          <button type="button" data-cmd="foreColor" data-val="#171717" title="Texto negro" aria-label="Texto negro">A</button>
          <span class="editor-sep" aria-hidden="true"></span>
          <button type="button" data-cmd="insertUnorderedList" data-toggle aria-pressed="false" title="Lista con viñetas" aria-label="Lista con viñetas">• Lista</button>
          <button type="button" data-cmd="insertOrderedList" data-toggle aria-pressed="false" title="Lista numerada" aria-label="Lista numerada">1. Lista</button>
          <button type="button" data-cmd="formatBlock" data-val="blockquote" title="Cita">Cita</button>
          <button type="button" data-cmd="createLink" title="Agregar enlace">Enlace</button>
          <button type="button" data-cmd="unlink" title="Quitar enlace">Quitar enlace</button>
          <span class="editor-sep" aria-hidden="true"></span>
          <button type="button" data-cmd="undo" title="Deshacer" aria-label="Deshacer">↶</button>
          <button type="button" data-cmd="redo" title="Rehacer" aria-label="Rehacer">↷</button>
          <button type="button" data-cmd="removeFormat" title="Quitar formato del texto">Limpiar</button>
        </div>
        <div id="editorCuerpo" class="editor-cuerpo ccpm-formato" role="textbox" aria-multiline="true" aria-label="Texto completo" spellcheck="true"></div>
      </div>
      <p id="editorError" class="mini" role="alert" style="color:#b3000c" hidden></p>
      <p class="mini muted">Selecciona texto y aplica formato desde la barra. Los cambios se guardan con la publicación.</p>
    </div>

    <div class="panel" data-tour="ed-fotos">
      <h2>Imágenes de la publicación</h2>
      <p class="mini muted">Asigna miniatura, portada e interior por separado. La franja panorámica del Home es opcional; si no la asignas, utiliza la portada. Las fotos de galería son independientes.</p>
      <?php foreach ([
          'miniatura_id' => ['1. Miniatura', 'Para las tarjetas y listados. Formato horizontal recomendado (2:1): 800 × 400 px.', $imgMini, 'fotoMiniatura'],
          'portada_id' => ['2. Portada', 'Para los destacados del inicio y al compartir la publicación. Formato panorámico (2:1): 1600 × 800 px.', $imgPortada, 'fotoPortada']
      ] as $claveFoto => [$nombreFoto, $ayudaFoto, $medioFoto, $vistaFoto]): ?>
      <div style="margin-top:18px;padding-bottom:18px;border-bottom:1px solid #ddd">
        <label class="label"><?= h($nombreFoto) ?></label>
        <p class="mini muted"><?= h($ayudaFoto) ?></p>
        <input type="hidden" name="<?= h($claveFoto) ?>" id="<?= h($claveFoto) ?>" value="<?= (int)($datos[$claveFoto] ?? 0) ?: '' ?>">
        <div class="foto-principal foto-panoramica" id="<?= h($vistaFoto) ?>"><?php if ($medioFoto): ?><img src="<?= h(media_url($medioFoto['miniatura'])) ?>" alt="" data-ancho="<?= (int)$medioFoto['ancho'] ?>" data-alto="<?= (int)$medioFoto['alto'] ?>"><?php else: ?><span class="muted mini">Automática si no asignas una imagen</span><?php endif; ?></div>
        <p class="mini aviso-proporcion" id="aviso_<?= h($claveFoto) ?>" role="status" hidden></p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
          <button type="button" class="btn btnline" data-elegir="<?= h($claveFoto) ?>">Elegir de la biblioteca</button>
          <label class="btn btnline">Subir imagen<input type="file" name="<?= h($claveFoto) ?>_nueva" accept="image/jpeg,image/png,image/webp" hidden data-previa="<?= h($vistaFoto) ?>" data-variante="<?= h($claveFoto) ?>"></label>
          <button type="button" class="btn btnline" data-quitar-variante="<?= h($claveFoto) ?>">Quitar</button>
        </div>
      </div>
      <?php endforeach; ?>
      <label class="label" style="margin-top:18px">3. Imagen interior (foto principal)</label>
      <p class="mini muted">Se muestra dentro del artículo, en su proporción original y sin recortes. Dimensión recomendada: 1600 px en el lado mayor (por ejemplo, 1600 × 1200 px en formato horizontal 4:3).</p>
      <input type="hidden" name="imagen_id" id="imagen_id" value="<?= (int)($c['imagen_id'] ?? 0) ?: '' ?>">
      <div class="foto-principal foto-interior" id="fotoPrincipal"><?php if ($img): ?><img src="<?= h(media_url($img['miniatura'])) ?>" alt=""><?php else: ?><span class="muted mini">Sin foto principal</span><?php endif; ?></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
        <button type="button" class="btn btnline" data-elegir="principal">Elegir de la biblioteca</button>
        <label class="btn btnline">Subir nueva<input type="file" name="imagen_nueva" accept="image/jpeg,image/png,image/webp" hidden data-previa="fotoPrincipal"></label>
        <button type="button" class="btn btnline" id="quitarPrincipal">Quitar</button>
      </div>
      <div class="editor-franja">
        <label class="label">4. Franja panorámica del Home (opcional)</label>
        <p class="mini muted">Para el recuadro horizontal bajo el carrusel principal. Recomendado: 1600 × 267 px (aprox. 6:1). Si no subes otra imagen, ajusta el encuadre de la portada existente. En móviles se usa la portada normal.</p>
        <input type="hidden" name="franja_id" id="franja_id" value="<?= (int)($datos['franja_id'] ?? 0) ?: '' ?>">
        <div id="fotoFranja" hidden><?php if ($imgFranja): ?><img src="<?= h(media_url($imgFranja['miniatura'])) ?>" alt=""><?php endif; ?></div>
        <p class="mini muted" id="franjaOrigen"></p>
        <div class="franja-previa" id="franjaPrevia" aria-label="Vista previa de la franja de escritorio">
          <div id="franjaFondo" class="franja-fondo"></div>
          <div class="franja-texto"><span><?= h($mod['singular']) ?></span><strong id="franjaTitulo"><?= h($c['titulo'] ?? 'Título de la publicación') ?></strong></div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
          <button type="button" class="btn btnline" data-elegir="franja_id">Elegir de la biblioteca</button>
          <label class="btn btnline">Subir imagen<input type="file" name="franja_id_nueva" accept="image/jpeg,image/png,image/webp" hidden data-previa="fotoFranja" data-variante="franja_id"></label>
          <button type="button" class="btn btnline" data-quitar-variante="franja_id">Usar portada normal</button>
        </div>
        <div class="franja-controles">
          <label for="franja_x">Encuadre horizontal <output id="franjaXValor"></output></label>
          <input type="range" id="franja_x" name="franja_x" min="0" max="100" value="<?= max(0,min(100,(int)($datos['franja_x'] ?? 50))) ?>">
          <label for="franja_y">Encuadre vertical <output id="franjaYValor"></output></label>
          <input type="range" id="franja_y" name="franja_y" min="0" max="100" value="<?= max(0,min(100,(int)($datos['franja_y'] ?? 50))) ?>">
          <button type="button" class="btn btnline" id="franjaCentrar">Centrar imagen</button>
        </div>
      </div>
      <label class="label" style="margin-top:22px">5. Galería de imágenes adicionales</label>
      <input type="hidden" name="galeria" id="galeria" value="<?= h(implode(',', $galeria)) ?>">
      <div class="galeria-edit" id="galeriaEdit">
        <?php foreach ($galeria as $gid): $gm = medio((int)$gid); if (!$gm) continue; ?>
          <figure data-id="<?= (int)$gid ?>"><img src="<?= h(media_url($gm['miniatura'])) ?>" alt=""><button type="button" aria-label="Quitar foto">×</button></figure>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
        <button type="button" class="btn btnline" data-elegir="galeria">Agregar desde la biblioteca</button>
        <label class="btn btnline">Subir fotos<input type="file" name="galeria_nuevas[]" accept="image/jpeg,image/png,image/webp" multiple hidden data-previa="galeriaNuevas"></label>
      </div>
      <p class="mini muted" id="galeriaNuevas"></p>
      <?php if ($tipo === 'evento'): ?>
      <div style="margin-top:22px;padding-top:16px;border-top:1px solid #ddd">
        <h3>Fotos de portada (Home)</h3>
        <p class="mini muted">Elige hasta 3 fotos de la foto principal o galería, en el orden que quieras mostrarlas. Si no eliges ninguna, se usa la portada independiente, o la imagen de respaldo. Si eliges fotos aquí, esta selección prevalece para «Así fue». Las nuevas subidas se pueden elegir después de guardar. Formato recomendado para el carrusel: 2:1 (1600 × 800 px).</p>
        <input type="hidden" id="portadaFotos" name="portada_fotos" value="<?= h(implode(',', array_slice((array)($datos['portada_fotos'] ?? []), 0, 3))) ?>">
        <p id="portadaCuenta" class="mini muted" aria-live="polite"></p>
        <div id="portadaOpciones" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px"></div>
      </div>
      <?php endif; ?>
      <p class="mini muted">JPG, PNG o WEBP hasta 12 MB. Se reducen automáticamente para que la web cargue rápido.</p>
    </div>
  </fieldset>

  <div class="acciones">
    <div class="panel" data-tour="ed-publicar">
      <h2>Publicación</h2>
      <?php if (!$soloLectura): ?>
        <div style="display:grid;gap:8px">
        <?php if (puede_publicar()): ?>
          <button class="btn btnred" name="accion" value="publicar"><?= $publicado ? 'Guardar cambios (publicado)' : 'Guardar y publicar' ?></button>
          <?php if (!$publicado): ?><button class="btn btnline" name="accion" value="borrador">Guardar borrador</button><?php endif; ?>
        <?php else: ?>
          <button class="btn btnblack" name="accion" value="revision">Enviar a revisión</button>
          <button class="btn btnline" name="accion" value="borrador">Guardar borrador</button>
        <?php endif; ?>
        </div>
        <p class="mini muted" style="margin-top:10px"><?= puede_publicar() ? 'Al publicar, el cambio se ve en el sitio de inmediato.' : 'Tu rol crea borradores y los envía a revisión; un editor los publica.' ?></p>
      <?php endif; ?>
      <?php if ($id && puede_publicar()): ?>
        <input type="hidden" name="version_guardada" value="<?= h($c['actualizado']) ?>">
        <?php if ($c['estado'] !== 'archivado'): ?>
          <div style="margin-top:14px;padding-top:14px;border-top:1px solid #eee">
            <label class="label" for="nuevo_tipo">Cambiar sección</label>
            <?php $seccionActual = $tipo === 'evento' ? ($asiFue ? 'asi-fue' : 'agenda') : $tipo; ?>
            <select class="field" id="nuevo_tipo" name="nuevo_tipo">
              <option value="">Selecciona otra sección…</option>
              <?php foreach (['agenda'=>'Agenda y próximas actividades','asi-fue'=>'Así fue','exposicion'=>'Exposiciones','noticia'=>'Noticias','educacion'=>'Educación'] as $k => $nombre): if ($k === $seccionActual) continue; ?>
                <option value="<?= h($k) ?>"><?= h($nombre) ?></option>
              <?php endforeach; ?>
            </select>
            <div id="fechaMoverGrupo" hidden style="margin-top:10px">
              <label class="label" id="fechaMoverLabel" for="fecha_mover">Fecha de realización</label>
              <input class="field" type="date" name="fecha_mover" id="fecha_mover" value="" disabled>
              <p class="mini muted" id="fechaMoverAyuda"></p>
            </div>
            <button class="btn btnline" style="margin-top:8px" id="btnMover" name="accion" value="mover" formnovalidate disabled>Mover a otra sección</button>
            <p class="mini muted">Conserva texto, fotos e historial. Si está publicado, se retirará del sitio hasta volver a publicarlo.</p>
          </div>
        <?php endif; ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:14px;border-top:1px solid #eee">
          <?php if ($publicado): ?><button class="btn btnline" name="accion" value="despublicar" formnovalidate onclick="return confirm('¿Retirar del sitio?')">Retirar del sitio</button><?php endif; ?>
          <button class="btn btnline" name="accion" value="eliminar" formnovalidate style="color:#b00020;border-color:#b00020" onclick="return confirm('¿Enviar a la papelera? Se retirará del sitio y podrá recuperarse como borrador.')">Enviar a papelera</button>
          <?php if ($c['estado'] !== 'archivado'): ?><button class="btn btnline" name="accion" value="archivar" formnovalidate onclick="return confirm('¿Archivar? Dejará de verse en el sitio.')">Archivar</button>
          <?php else: ?><button class="btn btnline" name="accion" value="restaurar" formnovalidate>Restaurar</button><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="panel">
      <h3>Vista previa de la tarjeta</h3>
      <div class="previa-tarjeta" id="previa">
        <div class="pv-img" id="pvImg"><?php if ($imgPrevia): ?><img src="<?= h(media_url($imgPrevia['miniatura'])) ?>" alt=""><?php endif; ?></div>
        <div class="pv-cuerpo"><span class="pv-tipo" id="pvTipo"></span><b id="pvTitulo"></b><p id="pvDesc"></p></div>
      </div>
    </div>

    <?php if ($versiones || $paginaVersiones>1): ?>
    <div class="panel" id="versiones-recuperables">
      <h3>Versiones recuperables</h3>
      <p class="mini muted">Restaurar conserva la versión actual en el historial y deja la publicación como borrador<?= $publicado ? ' (se retira del sitio)' : '' ?>.</p>
      <?php foreach ($versiones as $v): $snap=json_decode($v['instantanea'],true) ?: []; ?>
      <details style="margin-top:10px;border-bottom:1px solid #ddd;padding-bottom:8px">
        <summary><?= h(date('d-m-Y H:i',strtotime($v['creada']))) ?> · <?= h($v['autor'].' · '.$v['accion']) ?></summary>
        <p><strong><?= h($snap['titulo'] ?? '') ?></strong></p><div class="mini" style="white-space:pre-wrap;max-height:200px;overflow:auto"><?= h($snap['cuerpo'] ?? '') ?></div>
        <?php if (($snap['tipo'] ?? '') === $tipo && empty($snap['eliminado_en'])): ?>
        <button class="btn btnline" name="version_restaurar" value="<?= (int)$v['id'] ?>" formnovalidate onclick="return confirm('¿Restaurar esta versión como borrador?<?= $publicado ? ' Se retirará del sitio.' : '' ?>')">Restaurar versión</button>
        <?php else: ?><p class="mini muted">Versión de otra sección o de papelera: solo consulta.</p><?php endif; ?>
      </details>
      <?php endforeach; ?>
      <div style="display:flex;gap:10px;margin-top:8px">
        <?php if ($paginaVersiones>1): ?><a class="mini" href="editar.php?id=<?= $id ?>&amp;versiones_pagina=<?= $paginaVersiones-1 ?>#versiones-recuperables">Más recientes</a><?php endif; ?>
        <?php if ($hayVersionesAnteriores): ?><a class="mini" href="editar.php?id=<?= $id ?>&amp;versiones_pagina=<?= $paginaVersiones+1 ?>#versiones-recuperables">Más antiguas</a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php if ($hist): ?>
    <div class="panel">
      <h3>Historial</h3>
      <ul class="timeline">
        <?php foreach ($hist as $e): ?><li class="estado"><strong><?= h(ucfirst($e['accion'])) ?></strong><small><?= h($e['autor']) ?> · <?= h(date('d-m-Y H:i', strtotime($e['creada']))) ?></small><?php if ($e['detalle'] !== ''): ?><small><?= h($e['detalle']) ?></small><?php endif; ?></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>
</form>

<!-- Selector de la biblioteca -->
<div class="selector" id="selector" hidden>
  <div class="selector-caja" role="dialog" aria-modal="true" aria-labelledby="selTitulo">
    <div class="selector-cab"><div><h2 id="selTitulo">Biblioteca de fotos</h2><p class="mini muted" id="selModo"></p></div><button type="button" class="btn btnline" id="selCerrar">Cerrar</button></div>
    <div class="selector-tools">
      <button type="button" class="btn btnline" id="selVolver" hidden>← Carpetas</button>
      <input class="field" id="selBuscar" type="search" placeholder="Buscar carpeta…" aria-label="Buscar en la biblioteca" autocomplete="off">
      <button type="button" class="btn btnline" id="selTodas">Todas las fotos</button>
    </div>
    <div class="selector-info"><strong id="selUbicacion">Carpetas</strong><span class="mini muted" id="selEstado" role="status" aria-live="polite"></span></div>
    <div class="selector-grid selector-carpetas" id="selGrid"><p class="muted">Cargando…</p></div>
    <div class="selector-pie" id="selPie" hidden><button type="button" class="btn btnline" id="selAnterior">← Anterior</button><span class="mini" id="selPagina"></span><button type="button" class="btn btnline" id="selSiguiente">Siguiente →</button></div>
  </div>
</div>
<script>
(function () {
  var $ = function (s) { return document.querySelector(s); };
  var modo = null;
  // Destinos de traslado: Agenda y Así fue son vistas del mismo módulo.
  var destinoMover = $('#nuevo_tipo'), fechaMover = $('#fecha_mover'), btnMover = $('#btnMover');
  if (destinoMover && fechaMover && btnMover) {
    var hoyMover = <?= json_encode(date('Y-m-d')) ?>, ayerMover = <?= json_encode(date('Y-m-d', strtotime('-1 day'))) ?>;
    function actualizarDestinoMover() {
      var v = destinoMover.value, historico = v === 'asi-fue', requiereFecha = historico || v === 'agenda';
      $('#fechaMoverGrupo').hidden = !requiereFecha;
      fechaMover.disabled = !requiereFecha;
      fechaMover.required = requiereFecha;
      fechaMover.min = v === 'agenda' ? hoyMover : '';
      fechaMover.max = historico ? ayerMover : '';
      $('#fechaMoverLabel').textContent = historico ? 'Fecha de realización' : 'Fecha de la actividad';
      $('#fechaMoverAyuda').textContent = historico ? 'Debe ser anterior a hoy. Si fue un ciclo, puedes indicar su fecha de cierre.' : 'Debe ser hoy o una fecha futura.';
      btnMover.disabled = !v;
    }
    destinoMover.addEventListener('change', function() { fechaMover.value = ''; actualizarDestinoMover(); });
    btnMover.addEventListener('click', function(e) {
      if (!destinoMover.value || (!fechaMover.disabled && !fechaMover.reportValidity())) { e.preventDefault(); return; }
      if (!confirm('¿Mover la versión guardada a ' + destinoMover.options[destinoMover.selectedIndex].text + '? Quedará como borrador; guarda antes cualquier cambio pendiente.')) e.preventDefault();
    });
    actualizarDestinoMover();
  }
  // Vista previa en vivo
  function previa() {
    $('#pvTitulo').textContent = $('#titulo').value || 'Título';
    var t = document.getElementById('f_tipo'), s = document.getElementById('f_sub');
    $('#pvTipo').textContent = (t && t.value) || <?= json_encode(ucfirst($mod['singular'])) ?>;
    var d = document.getElementById('f_desc') || document.getElementById('f_bajada');
    $('#pvDesc').textContent = (s && s.value) || (d && d.value) || '';
  }
  document.getElementById('formEditar').addEventListener('input', previa); previa();

  // Selección de portada: solo imágenes que pertenecen a esta actividad.
  function pintarPortadas() {
    var campo = $('#portadaFotos'), cont = $('#portadaOpciones');
    if (!campo || !cont) return;
    var opciones = new Map(), principal = $('#imagen_id').value, img = $('#fotoPrincipal img');
    if (principal && img) opciones.set(principal, img.src);
    document.querySelectorAll('#galeriaEdit figure').forEach(function(f) { var im = f.querySelector('img'); if (im) opciones.set(f.dataset.id, im.src); });
    var ids = campo.value.split(',').filter(function(id) { return opciones.has(id); }).slice(0,3);
    campo.value = ids.join(',');
    $('#portadaCuenta').textContent = ids.length + ' / 3 seleccionadas' + (ids.length ? '' : ' · portada automática');
    cont.replaceChildren();
    opciones.forEach(function(src,id) {
      var pos = ids.indexOf(id), boton = document.createElement('button'), foto = document.createElement('img'), texto = document.createElement('span');
      boton.type = 'button'; boton.className = 'btn btnline'; boton.style.cssText = 'display:grid;gap:5px;min-width:0;padding:5px;text-align:center;border:2px solid ' + (pos >= 0 ? '#e3000f' : '#ddd');
      boton.setAttribute('aria-pressed', String(pos >= 0)); boton.disabled = <?= $soloLectura ? 'true' : 'false' ?> || (pos < 0 && ids.length >= 3);
      foto.src = src; foto.alt = ''; foto.style.cssText = 'width:100%;height:74px;object-fit:cover';
      texto.textContent = pos >= 0 ? 'Portada ' + (pos + 1) + ' · Quitar' : 'Elegir portada';
      boton.append(foto,texto);
      boton.addEventListener('click', function() { if (pos >= 0) ids.splice(pos,1); else if (ids.length < 3) ids.push(id); campo.value = ids.join(','); pintarPortadas(); });
      cont.append(boton);
    });
  }
  // Galería: quitar
  function syncGal() { $('#galeria').value = Array.prototype.map.call(document.querySelectorAll('#galeriaEdit figure'), function (f) { return f.dataset.id; }).join(','); pintarPortadas(); refrescarFranja(); }
  $('#galeriaEdit').addEventListener('click', function (e) { if (e.target.tagName === 'BUTTON') { e.target.parentNode.remove(); syncGal(); } });
  var variantes = {miniatura_id:'fotoMiniatura', portada_id:'fotoPortada', franja_id:'fotoFranja'};
  function refrescarFranja() {
    var propia = $('#fotoFranja img'), im = propia || $('#fotoPortada img') || $('#fotoPrincipal img') || $('#fotoMiniatura img') || $('#galeriaEdit img');
    var fondo = $('#franjaFondo'), x = $('#franja_x').value, y = $('#franja_y').value;
    fondo.replaceChildren();
    if (im) {
      var copia = im.cloneNode(); copia.removeAttribute('style'); copia.style.objectPosition = x+'% '+y+'%'; fondo.append(copia);
    }
    $('#franjaOrigen').textContent = propia ? 'Imagen exclusiva de la franja' : im ? 'Usando imagen de portada o respaldo' : 'Sin imagen de fondo';
    $('#franjaXValor').textContent = x+'%'; $('#franjaYValor').textContent = y+'%';
    $('#franjaTitulo').textContent = $('#titulo').value || 'Título de la publicación';
  }
  ['#franja_x','#franja_y','#titulo'].forEach(function(s){$(s).addEventListener('input',refrescarFranja);});
  $('#franjaCentrar').addEventListener('click',function(){$('#franja_x').value=50;$('#franja_y').value=50;refrescarFranja();});
  function refrescarPreviaFoto() {
    var im = $('#fotoMiniatura img') || $('#fotoPrincipal img') || $('#fotoPortada img');
    $('#pvImg').replaceChildren();
    if (im) { var copia = im.cloneNode(); copia.removeAttribute('style'); $('#pvImg').append(copia); }
    refrescarFranja();
  }
  function verificarProporcion(k) {
    if (k === 'franja_id') return;
    var cont = $('#' + variantes[k]), im = cont.querySelector('img'), aviso = $('#aviso_' + k);
    aviso.hidden = true; aviso.textContent = ''; aviso.classList.remove('fuera');
    if (!im) return;
    function mostrar() {
      if (cont.querySelector('img') !== im) return;
      var w = Number(im.dataset.ancho) || im.naturalWidth, h = Number(im.dataset.alto) || im.naturalHeight;
      if (!w || !h) return;
      var fuera = Math.abs(w / h - 2) > 0.02;
      var recomendado = k === 'miniatura_id' ? '800 × 400 px' : '1600 × 800 px';
      aviso.textContent = (fuera ? 'Atención: ' : 'Proporción correcta: ') + w + ' × ' + h + ' px. ' +
        (fuera ? 'No es 2:1; se recortará al centro para llenar el marco. Recomendado: ' + recomendado + '.' : 'La imagen llena el marco 2:1 sin recortes.');
      aviso.classList.toggle('fuera', fuera); aviso.hidden = false;
    }
    if (im.complete || (im.dataset.ancho && im.dataset.alto)) mostrar();
    else im.addEventListener('load', mostrar, {once:true});
  }
  function asignarVariante(k, id, src, ancho, alto) {
    $('#' + k).value = id || '';
    var cont = $('#' + variantes[k]); cont.replaceChildren();
    if (src) { var im = document.createElement('img'); im.src = src; im.alt = ''; if (ancho && alto) { im.dataset.ancho=ancho; im.dataset.alto=alto; } cont.append(im); }
    else { var span = document.createElement('span'); span.className = 'muted mini'; span.textContent = 'Automática si no asignas una imagen'; cont.append(span); }
    verificarProporcion(k); refrescarPreviaFoto();
  }
  Object.keys(variantes).forEach(verificarProporcion);
  refrescarPreviaFoto();
  document.querySelectorAll('[data-quitar-variante]').forEach(function(b) {
    b.addEventListener('click', function() { var k=b.dataset.quitarVariante; document.querySelector('[name="' + k + '_nueva"]').value=''; asignarVariante(k,'',''); });
  });
  $('#quitarPrincipal').addEventListener('click', function () { $('input[name="imagen_nueva"]').value = ''; $('#imagen_id').value = ''; $('#fotoPrincipal').innerHTML = '<span class="muted mini">Sin foto principal</span>'; refrescarPreviaFoto(); pintarPortadas(); });

  // Previsualizar archivos nuevos
  document.querySelectorAll('input[type=file][data-previa]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      if (inp.dataset.variante) {
        if (inp.files[0]) asignarVariante(inp.dataset.variante, '', URL.createObjectURL(inp.files[0]));
      } else if (inp.dataset.previa === 'fotoPrincipal' && inp.files[0]) {
        var url = URL.createObjectURL(inp.files[0]);
        $('#fotoPrincipal').innerHTML = '<img src="' + url + '" alt="">'; $('#pvImg').innerHTML = '<img src="' + url + '" alt="">';
        $('#imagen_id').value = ''; refrescarPreviaFoto(); pintarPortadas();
      } else if (inp.dataset.previa === 'galeriaNuevas') { $('#galeriaNuevas').textContent = inp.files.length ? inp.files.length + ' foto(s) nuevas se subirán al guardar.' : ''; }
    });
  });

  // Selector de biblioteca: navegación por carpetas y miniaturas paginadas.
  var sel = {carpetas:[], total:0, carpeta:null, nombre:'', pagina:1, paginas:1, solicitud:0, timer:null, origen:null};
  var normalizar = function(s) { return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase(); };
  function selMensaje(t) { var p=document.createElement('p'); p.className='muted selector-msg'; p.textContent=t; $('#selGrid').replaceChildren(p); }
  function selFetch(params) {
    return fetch('medios.php?' + new URLSearchParams(params),{credentials:'same-origin',cache:'no-store'}).then(function(r){if(!r.ok) throw Error('HTTP '+r.status);return r.json();});
  }
  function seleccionadas() { return new Set(Array.from(document.querySelectorAll('#galeriaEdit figure'),function(f){return f.dataset.id;})); }
  function selCarpetas() {
    sel.solicitud++; sel.carpeta=null; sel.pagina=1;
    $('#selVolver').hidden=true; $('#selTodas').hidden=false; $('#selPie').hidden=true;
    $('#selBuscar').placeholder='Buscar carpeta o categoría…'; $('#selUbicacion').textContent='Carpetas por publicación';
    var grid=$('#selGrid'); grid.classList.add('selector-carpetas'); grid.replaceChildren();
    var q=normalizar($('#selBuscar').value.trim());
    var lista=sel.carpetas.filter(function(c){return normalizar(c.nombre+' '+c.categoria+' '+c.fecha).includes(q);});
    // Prioriza las fotos ya asignadas a la publicación que se está editando.
    var propia=String(<?= (int)$id ?>);
    lista.sort(function(a,b){return Number(b.id===propia)-Number(a.id===propia);});
    $('#selEstado').textContent=lista.length+' carpetas · '+sel.total+' fotos en biblioteca';
    if(!lista.length){selMensaje('No se encontraron carpetas. Puedes revisar todas las fotos.');return;}
    lista.forEach(function(c){
      var b=document.createElement('button'); b.type='button'; b.className='selector-carpeta'; b.dataset.carpeta=c.id;
      var icono=document.createElement('span'); icono.className='selector-icono'; icono.textContent='▰'; icono.setAttribute('aria-hidden','true');
      var info=document.createElement('span'); var nombre=document.createElement('strong'); nombre.textContent=c.nombre;
      var detalle=document.createElement('small'); detalle.textContent=[c.categoria,c.fecha,c.id===propia?'Publicación actual':''].filter(Boolean).join(' · ');
      info.append(nombre,detalle); var cuenta=document.createElement('span'); cuenta.className='selector-cuenta'; cuenta.textContent=c.total+' fotos  ›';
      b.append(icono,info,cuenta); grid.append(b);
    });
    grid.scrollTop=0;
  }
  function selFotos(id,nombre,pagina,limpiar) {
    if(limpiar) $('#selBuscar').value='';
    sel.carpeta=id; sel.nombre=nombre; var turno=++sel.solicitud;
    $('#selVolver').hidden=false; $('#selTodas').hidden=id==='todas'; $('#selPie').hidden=true;
    $('#selBuscar').placeholder='Buscar por nombre de archivo o descripción…'; $('#selUbicacion').textContent=nombre;
    $('#selEstado').textContent='Cargando…';
    var grid=$('#selGrid'); grid.classList.remove('selector-carpetas'); selMensaje('Cargando fotografías…');
    selFetch({selector:'fotos',carpeta:id,pagina:String(pagina),q:$('#selBuscar').value.trim()}).then(function(data){
      if(turno!==sel.solicitud || $('#selector').hidden) return;
      sel.pagina=data.pagina; sel.paginas=data.paginas; grid.replaceChildren();
      $('#selEstado').textContent=data.total+' fotos'+(modo==='galeria'?' · '+seleccionadas().size+' en la galería':'');
      if(!data.fotos.length) selMensaje('No hay fotografías que coincidan con la búsqueda.');
      var elegidas=seleccionadas();
      data.fotos.forEach(function(x){
        var b=document.createElement('button'); b.type='button'; b.className='selector-foto'; b.dataset.id=String(x.id); b.dataset.mini=x.mini; b.dataset.ancho=x.ancho; b.dataset.alto=x.alto;
        var img=document.createElement('img'); img.src=x.mini; img.alt=x.alt||x.nombre||''; img.loading='lazy'; img.decoding='async';
        var t=document.createElement('span'); t.className='selector-nombre'; t.textContent=x.alt||x.nombre||('Foto '+x.id); t.title=t.textContent;
        var dim=document.createElement('small'); dim.textContent=x.ancho+' × '+x.alto;
        b.append(img,t,dim);
        if(modo==='galeria'&&elegidas.has(String(x.id))){b.classList.add('elegida');b.setAttribute('aria-pressed','true');}
        else if(modo==='galeria') b.setAttribute('aria-pressed','false');
        grid.append(b);
      });
      $('#selPie').hidden=data.paginas<=1; $('#selPagina').textContent='Página '+sel.pagina+' de '+sel.paginas;
      $('#selAnterior').disabled=sel.pagina<=1; $('#selSiguiente').disabled=sel.pagina>=sel.paginas;
      grid.scrollTop=0;
    }).catch(function(){if(turno===sel.solicitud){$('#selEstado').textContent='';selMensaje('No se pudieron cargar las fotos. Vuelve a la carpeta o repite la búsqueda.');}});
  }
  function cerrarSelector() {
    sel.solicitud++; clearTimeout(sel.timer); $('#selector').hidden=true;
    if(sel.origen)sel.origen.focus({preventScroll:true});
  }
  function abrir(m,origen) {
    modo=m; sel.origen=origen; sel.carpeta=null; sel.carpetas=[]; sel.total=0; sel.listaCargada=false; clearTimeout(sel.timer);
    $('#selector').hidden=false; $('#selBuscar').value=''; $('#selPie').hidden=true; $('#selVolver').hidden=true; $('#selTodas').hidden=false;
    $('#selBuscar').placeholder='Buscar carpeta o categoría…'; $('#selUbicacion').textContent='Carpetas por publicación';
    $('#selModo').textContent=m==='galeria'?'Agrega varias imágenes a la galería.':m==='miniatura_id'?'Selecciona la miniatura.':m==='portada_id'?'Selecciona la portada.':m==='franja_id'?'Selecciona la imagen de la franja panorámica.':'Selecciona la imagen principal.';
    $('#selCerrar').textContent=m==='galeria'?'Listo':'Cerrar'; $('#selEstado').textContent='Cargando…'; selMensaje('Cargando carpetas…');
    var turno=++sel.solicitud; $('#selBuscar').focus();
    selFetch({selector:'carpetas'}).then(function(data){
      if(turno!==sel.solicitud||$('#selector').hidden)return; sel.carpetas=data.carpetas;sel.total=data.total;sel.listaCargada=true;selCarpetas();
    }).catch(function(){if(turno===sel.solicitud){$('#selEstado').textContent='';selMensaje('No se pudo cargar la biblioteca. Ciérrala y vuelve a abrirla.');}});
  }
  document.querySelectorAll('[data-elegir]').forEach(function(b){b.addEventListener('click',function(){abrir(b.dataset.elegir,b);});});
  $('#selCerrar').addEventListener('click',cerrarSelector);
  $('#selector').addEventListener('click',function(e){if(e.target===$('#selector'))cerrarSelector();});
  $('#selector').addEventListener('keydown',function(e){if(e.key==='Escape'){e.preventDefault();cerrarSelector();}});
  $('#selVolver').addEventListener('click',function(){clearTimeout(sel.timer);$('#selBuscar').value='';selCarpetas();});
  $('#selTodas').addEventListener('click',function(){clearTimeout(sel.timer);selFotos('todas','Todas las fotos',1,true);});
  $('#selBuscar').addEventListener('input',function(){clearTimeout(sel.timer);if(sel.carpeta===null){if(sel.listaCargada)selCarpetas();return;}sel.solicitud++;sel.timer=setTimeout(function(){selFotos(sel.carpeta,sel.nombre,1,false);},250);});
  $('#selAnterior').addEventListener('click',function(){if(sel.pagina>1)selFotos(sel.carpeta,sel.nombre,sel.pagina-1,false);});
  $('#selSiguiente').addEventListener('click',function(){if(sel.pagina<sel.paginas)selFotos(sel.carpeta,sel.nombre,sel.pagina+1,false);});
  $('#selGrid').addEventListener('click',function(e){
    var folder=e.target.closest('[data-carpeta]');
    if(folder){var c=sel.carpetas.find(function(x){return x.id===folder.dataset.carpeta;});if(c)selFotos(c.id,c.nombre,1,true);return;}
    var b=e.target.closest('button[data-id]'); if(!b)return;
    if(variantes[modo]){
      document.querySelector('[name="' + modo + '_nueva"]').value='';
      asignarVariante(modo,b.dataset.id,b.dataset.mini,b.dataset.ancho,b.dataset.alto);cerrarSelector();
    }else if(modo==='principal'){
      $('input[name="imagen_nueva"]').value='';$('#imagen_id').value=b.dataset.id;
      var im=document.createElement('img');im.src=b.dataset.mini;im.alt='';$('#fotoPrincipal').replaceChildren(im);
      refrescarPreviaFoto();pintarPortadas();cerrarSelector();
    }else if(modo==='galeria'){
      if(!seleccionadas().has(b.dataset.id)){
        var fig=document.createElement('figure');fig.dataset.id=b.dataset.id;
        var foto=document.createElement('img');foto.src=b.dataset.mini;foto.alt='';
        var quitar=document.createElement('button');quitar.type='button';quitar.setAttribute('aria-label','Quitar foto');quitar.textContent='×';
        fig.append(foto,quitar);$('#galeriaEdit').append(fig);syncGal();
      }
      b.classList.add('elegida');b.setAttribute('aria-pressed','true');
      $('#selEstado').textContent=$('#selEstado').textContent.split(' · ')[0]+' · '+seleccionadas().size+' en la galería';
    }
  });
  pintarPortadas();
})();
</script>
<script src="../formato-editorial.js?v=<?= (int)@filemtime(dirname(__DIR__) . '/formato-editorial.js') ?>"></script>
<script src="editor-formato.js?v=<?= (int)@filemtime(__DIR__ . '/editor-formato.js') ?>"></script>
<script src="autoguardado.js?v=<?= (int)@filemtime(__DIR__ . '/autoguardado.js') ?>"></script>
<script src="archivo-enlace.js?v=<?= (int)@filemtime(__DIR__ . '/archivo-enlace.js') ?>" defer></script>
<?php pie();
