<?php
/* Funciones comunes del sistema de agendamiento.
   La configuración (credenciales MySQL) vive FUERA de public_html:
   /domains/culturasanbernardo.cl/privado/agenda-config.php  (ver docs/agenda-config.ejemplo.php) */

declare(strict_types=1);
date_default_timezone_set('America/Santiago');
mb_internal_encoding('UTF-8');

const BLOQUES = [
    'manana' => ['nombre' => 'Mañana', 'desde' => '09:00', 'hasta' => '13:00'],
    'tarde'  => ['nombre' => 'Tarde',  'desde' => '14:00', 'hasta' => '18:00'],
    'noche'  => ['nombre' => 'Noche',  'desde' => '19:00', 'hasta' => '22:00'],
];
const CERRADOS = ['01-01', '09-18', '09-19', '12-25'];
const MAX_SOLICITUDES_POR_HORA = 5;
// Casilla del centro que recibe las solicitudes y a la que responden las personas.
const AVISO_EMAIL = 'culturasanbdo@gmail.com';
// Casilla del dominio desde la que salen todos los correos (debe existir en Hostinger).
const REMITENTE = 'contactocc1m@culturasanbernardo.cl';

function config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $ruta = dirname(__DIR__, 3) . '/privado/agenda-config.php';
    if (!is_file($ruta)) {
        responder(['ok' => false, 'error' => 'El sistema de agendamiento aún no está configurado.'], 503);
    }
    $cfg = require $ruta;
    return $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = config();
    try {
        $pdo = new PDO(
            "mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4",
            $c['db_user'], $c['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
    } catch (Throwable $e) {
        error_log('agenda db: ' . $e->getMessage());
        responder(['ok' => false, 'error' => 'No pudimos conectar con la base de datos.'], 503);
    }
    // Misma intercalación que las tablas, para que las comparaciones de texto no fallen.
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS agenda_solicitudes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        fecha DATE NOT NULL,
        bloque ENUM('manana','tarde','noche') NOT NULL,
        tipo VARCHAR(60) NOT NULL,
        motivo TEXT NOT NULL,
        nombre VARCHAR(120) NOT NULL,
        email VARCHAR(160) NOT NULL,
        telefono VARCHAR(40) NOT NULL,
        estado ENUM('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
        clave_aprobada VARCHAR(20) NULL,
        token CHAR(64) NOT NULL,
        ip_hash CHAR(64) NOT NULL,
        creada DATETIME NOT NULL,
        gestionada DATETIME NULL,
        UNIQUE KEY uq_aprobada (clave_aprobada),
        KEY ix_fecha (fecha, estado),
        KEY ix_ip (ip_hash, creada)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    migrar($pdo);
    return $pdo;
}

/* Cambios de estructura versionados (se aplican una sola vez). */
const ESQUEMA_VERSION = 19;
function migrar(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS agenda_meta (k VARCHAR(40) PRIMARY KEY, v VARCHAR(100) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $v = (int)($pdo->query("SELECT v FROM agenda_meta WHERE k = 'esquema'")->fetchColumn() ?: 1);
    if ($v >= ESQUEMA_VERSION) return;

    if ($v < 2) {
        // Estados intermedios, propuesta de otra fecha y enlace de respuesta para la persona.
        $pdo->exec("ALTER TABLE agenda_solicitudes
            MODIFY estado ENUM('pendiente','info','propuesta','aprobada','rechazada','cancelada') NOT NULL DEFAULT 'pendiente',
            ADD COLUMN prop_fecha DATE NULL AFTER bloque,
            ADD COLUMN prop_bloque ENUM('manana','tarde','noche') NULL AFTER prop_fecha,
            ADD COLUMN token_persona CHAR(64) NULL AFTER token,
            ADD COLUMN actualizada DATETIME NULL AFTER gestionada");
        $pdo->exec("CREATE TABLE IF NOT EXISTS agenda_historial (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            solicitud_id INT UNSIGNED NOT NULL,
            tipo ENUM('creada','estado','nota','mensaje','respuesta','propuesta') NOT NULL,
            texto TEXT NOT NULL,
            usuario_id INT UNSIGNED NULL,
            autor VARCHAR(120) NOT NULL,
            creada DATETIME NOT NULL,
            KEY ix_sol (solicitud_id, creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS socio_usuarios (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(120) NOT NULL,
            email VARCHAR(160) NOT NULL,
            pass_hash VARCHAR(255) NOT NULL,
            rol ENUM('admin','editor','socio') NOT NULL DEFAULT 'socio',
            activo TINYINT(1) NOT NULL DEFAULT 1,
            creado DATETIME NOT NULL,
            ultimo_acceso DATETIME NULL,
            UNIQUE KEY uq_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS socio_intentos (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ip_hash CHAR(64) NOT NULL,
            creada DATETIME NOT NULL,
            KEY ix_ip (ip_hash, creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Historial inicial para solicitudes existentes.
        $pdo->exec("INSERT INTO agenda_historial (solicitud_id, tipo, texto, autor, creada)
                    SELECT id, 'creada', 'Solicitud recibida desde la web.', nombre, creada FROM agenda_solicitudes");
    }
    if ($v < 3) {
        // Invitaciones y recuperación de contraseña por enlace (se guarda solo la huella del enlace).
        $pdo->exec("ALTER TABLE socio_usuarios
            ADD COLUMN enlace_hash CHAR(64) NULL AFTER pass_hash,
            ADD COLUMN enlace_expira DATETIME NULL AFTER enlace_hash,
            ADD COLUMN activada TINYINT(1) NOT NULL DEFAULT 1 AFTER activo");
    }
    if ($v < 4) {
        // Gestor de contenidos: exposiciones, eventos, noticias y educación + biblioteca de fotos.
        $pdo->exec("CREATE TABLE IF NOT EXISTS medios (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            archivo VARCHAR(200) NOT NULL,
            miniatura VARCHAR(200) NOT NULL,
            original VARCHAR(200) NOT NULL,
            ancho INT UNSIGNED NOT NULL, alto INT UNSIGNED NOT NULL, bytes INT UNSIGNED NOT NULL,
            alt VARCHAR(250) NOT NULL DEFAULT '',
            subido_por INT UNSIGNED NULL,
            creado DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS contenidos (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tipo ENUM('evento','exposicion','noticia','educacion') NOT NULL,
            slug VARCHAR(120) NOT NULL,
            titulo VARCHAR(200) NOT NULL,
            estado ENUM('borrador','revision','publicado','archivado') NOT NULL DEFAULT 'borrador',
            datos MEDIUMTEXT NOT NULL,
            cuerpo MEDIUMTEXT NOT NULL,
            imagen_id INT UNSIGNED NULL,
            galeria TEXT NOT NULL,
            orden INT NOT NULL DEFAULT 0,
            creado DATETIME NOT NULL, creado_por INT UNSIGNED NULL,
            actualizado DATETIME NOT NULL, actualizado_por INT UNSIGNED NULL,
            publicado DATETIME NULL,
            UNIQUE KEY uq_slug (tipo, slug),
            KEY ix_tipo (tipo, estado)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS contenido_historial (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            contenido_id INT UNSIGNED NOT NULL,
            accion VARCHAR(40) NOT NULL,
            detalle VARCHAR(500) NOT NULL DEFAULT '',
            usuario_id INT UNSIGNED NULL,
            autor VARCHAR(120) NOT NULL,
            creada DATETIME NOT NULL,
            KEY ix_c (contenido_id, creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Carga inicial: el contenido que estaba escrito en app.js / datos-agenda.js, ya publicado.
        $semilla = dirname(__DIR__, 2) . '/socio/_semilla.json';
        if (is_file($semilla) && !(int)$pdo->query("SELECT COUNT(*) FROM contenidos")->fetchColumn()) {
            $ins = $pdo->prepare("INSERT INTO contenidos (tipo, slug, titulo, estado, datos, cuerpo, galeria, orden, creado, actualizado, publicado)
                                  VALUES (?, ?, ?, 'publicado', ?, ?, '[]', ?, NOW(), NOW(), NOW())");
            foreach (json_decode((string)file_get_contents($semilla), true) ?: [] as $tipo => $items) {
                foreach ($items as $i => $it) {
                    $slug = $it['id'] ?? slug_de($it['titulo']);
                    $titulo = $it['titulo'];
                    unset($it['id'], $it['titulo'], $it['futura'], $it['anterior']);
                    $ins->execute([$tipo, $slug, $titulo, json_encode($it, JSON_UNESCAPED_UNICODE), '', $i]);
                }
            }
        }
    }
    if ($v < 5) {
        // Newsletter: suscriptores, envíos y cola (para mandar por tandas).
        $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(160) NOT NULL,
            nombre VARCHAR(120) NOT NULL,
            token CHAR(64) NOT NULL,
            estado ENUM('activo','baja') NOT NULL DEFAULT 'activo',
            ip_hash CHAR(64) NOT NULL DEFAULT '',
            creado DATETIME NOT NULL,
            baja DATETIME NULL,
            UNIQUE KEY uq_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter_envios (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clave VARCHAR(30) NOT NULL,
            asunto VARCHAR(200) NOT NULL,
            cuerpo MEDIUMTEXT NOT NULL,
            total INT UNSIGNED NOT NULL DEFAULT 0,
            enviados INT UNSIGNED NOT NULL DEFAULT 0,
            fallidos INT UNSIGNED NOT NULL DEFAULT 0,
            estado ENUM('enviando','terminado') NOT NULL DEFAULT 'enviando',
            creado DATETIME NOT NULL,
            terminado DATETIME NULL,
            UNIQUE KEY uq_clave (clave)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter_cola (
            envio_id INT UNSIGNED NOT NULL,
            suscriptor_id INT UNSIGNED NOT NULL,
            enviado DATETIME NULL,
            ok TINYINT(1) NULL,
            PRIMARY KEY (envio_id, suscriptor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS limites (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clave CHAR(64) NOT NULL,
            creada DATETIME NOT NULL,
            KEY ix (clave, creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($v < 6) {
        $pdo->exec("ALTER TABLE newsletter_envios ADD COLUMN html MEDIUMTEXT NULL AFTER cuerpo");
    }
    if ($v < 7) {
        // Tutorial guiado del panel: partes pendientes por usuario ('auto' = las de su rol; NULL = nada pendiente).
        $pdo->exec("ALTER TABLE socio_usuarios
            ADD COLUMN tour_modulos VARCHAR(200) NULL AFTER activada,
            ADD COLUMN tour_visto DATETIME NULL AFTER tour_modulos,
            ADD COLUMN tour_resultado VARCHAR(20) NULL AFTER tour_visto");
        // Todas las cuentas existentes lo ven una vez al ingresar.
        $pdo->exec("UPDATE socio_usuarios SET tour_modulos = 'auto'");
    }
    if ($v < 8) {
        // Archivo de actividades: una carpeta privada por actividad, donde la organización sube su material
        // (afiche, fotos, videos) con un enlace personal. Los archivos viven fuera de la web (privado/archivo).
        $pdo->exec("CREATE TABLE IF NOT EXISTS archivo_carpetas (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(200) NOT NULL,
            fecha DATE NOT NULL,
            organizacion VARCHAR(160) NOT NULL DEFAULT '',
            contacto VARCHAR(120) NOT NULL,
            email VARCHAR(160) NOT NULL,
            solicitud_id INT UNSIGNED NULL,
            token CHAR(64) NOT NULL,
            carpeta VARCHAR(200) NOT NULL,
            estado ENUM('abierta','cerrada') NOT NULL DEFAULT 'abierta',
            autoriza TINYINT(1) NOT NULL DEFAULT 0,
            autoriza_fecha DATETIME NULL,
            creditos VARCHAR(300) NOT NULL DEFAULT '',
            rec_previo DATETIME NULL,
            rec_post DATETIME NULL,
            rec_post2 DATETIME NULL,
            aviso_equipo DATETIME NULL,
            ultima_subida DATETIME NULL,
            creada DATETIME NOT NULL,
            creada_por INT UNSIGNED NULL,
            KEY ix_fecha (fecha),
            KEY ix_sol (solicitud_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS archivo_archivos (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            carpeta_id INT UNSIGNED NOT NULL,
            nombre VARCHAR(255) NOT NULL,
            ruta VARCHAR(255) NOT NULL,
            mini VARCHAR(255) NULL,
            tipo VARCHAR(80) NOT NULL,
            bytes BIGINT UNSIGNED NOT NULL,
            medio_id INT UNSIGNED NULL,
            subido DATETIME NOT NULL,
            KEY ix_carpeta (carpeta_id, subido)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS archivo_subidas (
            id CHAR(32) PRIMARY KEY,
            carpeta_id INT UNSIGNED NOT NULL,
            nombre VARCHAR(255) NOT NULL,
            bytes BIGINT UNSIGNED NOT NULL,
            recibido BIGINT UNSIGNED NOT NULL DEFAULT 0,
            creada DATETIME NOT NULL,
            KEY ix_creada (creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($v < 9) {
        // Registro de operaciones de la integración editorial (API para ChatGPT / GitHub Actions).
        $pdo->exec("CREATE TABLE IF NOT EXISTS editorial_registro (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            creada DATETIME NOT NULL,
            accion VARCHAR(30) NOT NULL,
            tipo VARCHAR(20) NULL,
            contenido_id INT UNSIGNED NULL,
            ok TINYINT(1) NOT NULL,
            status SMALLINT UNSIGNED NOT NULL,
            detalle VARCHAR(300) NOT NULL DEFAULT '',
            origen VARCHAR(40) NOT NULL DEFAULT 'api',
            usuario_id INT UNSIGNED NULL,
            ip_hash CHAR(64) NOT NULL,
            KEY ix_creada (creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    if ($v < 10) {
        // SET conserva los valores históricos de un bloque. Índices únicos por fecha y bloque
        // garantizan que las aprobaciones simultáneas no puedan solaparse.
        $pdo->exec("ALTER TABLE agenda_solicitudes
            MODIFY bloque SET('manana','tarde','noche') NOT NULL,
            MODIFY prop_bloque SET('manana','tarde','noche') NULL,
            ADD COLUMN reserva_manana DATE GENERATED ALWAYS AS (CASE WHEN estado = 'aprobada' AND (bloque + 0 & 1) <> 0 THEN fecha ELSE NULL END) STORED,
            ADD COLUMN reserva_tarde DATE GENERATED ALWAYS AS (CASE WHEN estado = 'aprobada' AND (bloque + 0 & 2) <> 0 THEN fecha ELSE NULL END) STORED,
            ADD COLUMN reserva_noche DATE GENERATED ALWAYS AS (CASE WHEN estado = 'aprobada' AND (bloque + 0 & 4) <> 0 THEN fecha ELSE NULL END) STORED,
            ADD UNIQUE KEY uq_reserva_manana (reserva_manana),
            ADD UNIQUE KEY uq_reserva_tarde (reserva_tarde),
            ADD UNIQUE KEY uq_reserva_noche (reserva_noche)");
    }
    if ($v < 11) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS web_visitas_diarias (
            fecha DATE NOT NULL,
            ruta VARCHAR(190) NOT NULL,
            origen VARCHAR(24) NOT NULL,
            evento VARCHAR(24) NOT NULL,
            cantidad BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (fecha, ruta, origen, evento)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    if ($v < 12) {
        // Vinculación explícita: una carpeta de recepción pertenece a un evento editorial.
        $pdo->exec("CREATE TABLE IF NOT EXISTS evento_material (
            carpeta_id INT UNSIGNED NOT NULL PRIMARY KEY,
            contenido_id INT UNSIGNED NOT NULL,
            KEY ix_evento (contenido_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    if ($v < 13) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS anden_canciones (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            titulo VARCHAR(180) NOT NULL,
            artista VARCHAR(180) NOT NULL,
            youtube_id CHAR(11) NULL,
            archivo VARCHAR(36) NOT NULL UNIQUE,
            bytes INT UNSIGNED NOT NULL,
            orden INT UNSIGNED NOT NULL DEFAULT 0,
            publicada TINYINT(1) NOT NULL DEFAULT 0,
            creada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY ix_publicada_orden (publicada,orden,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    if ($v < 14) {
        $pdo->exec("ALTER TABLE anden_canciones MODIFY archivo VARCHAR(36) NULL");
        if (!$pdo->query("SHOW COLUMNS FROM anden_canciones LIKE 'tipo'")->fetch()) {
            $pdo->exec("ALTER TABLE anden_canciones ADD COLUMN tipo ENUM('mp3','youtube') NOT NULL DEFAULT 'mp3'");
        }
        // Conserva los MP3 existentes. Incorpora los enlaces originales que aún no tienen ficha.
        $videos = [
            ['iaW8hyvSEOk','KILA (Prod. Keyjay)','Xina Le Fleur'],
            ['me064JElUW8','Más Allá (Natural Session)','CIRO & Los A PASO LENTO'],
            ['M_YxgOf60j8','Dirigible (ft. KeyJaybeats) · Eterno Vigor','FatKais'],
            ['tWJjlt5uh-Y','Selección local 04','Artistas de San Bernardo']
        ];
        $buscar = $pdo->prepare("SELECT id FROM anden_canciones WHERE youtube_id=? LIMIT 1");
        $insertar = $pdo->prepare("INSERT INTO anden_canciones (titulo,artista,youtube_id,archivo,bytes,orden,publicada,tipo) VALUES (?,?,?,NULL,0,?,1,'youtube')");
        foreach ($videos as $i => [$video,$titulo,$artista]) {
            $buscar->execute([$video]);
            if (!$buscar->fetchColumn()) $insertar->execute([$titulo,$artista,$video,1000+$i*10]);
        }
    }
    if ($v < 15) {
        // Completa los datos de las fichas provisionales sin modificar canciones MP3 ni ediciones manuales.
        $actualizar = $pdo->prepare("UPDATE anden_canciones SET titulo=?, artista=? WHERE youtube_id=? AND tipo='youtube' AND titulo=?");
        $actualizar->execute(['Más Allá (Natural Session)','CIRO & Los A PASO LENTO','me064JElUW8','Selección local 02']);
        $actualizar->execute(['Dirigible (ft. KeyJaybeats) · Eterno Vigor','FatKais','M_YxgOf60j8','Selección local 03']);
    }
    if ($v < 16) {
        if (!$pdo->query("SHOW COLUMNS FROM agenda_solicitudes LIKE 'interna'")->fetch()) {
            $pdo->exec("ALTER TABLE agenda_solicitudes ADD COLUMN interna TINYINT(1) NOT NULL DEFAULT 0");
        }
    }
    if ($v < 17) {
        // Contactos privados: nunca forman parte del JSON editorial ni de su API pública.
        $pdo->exec("CREATE TABLE IF NOT EXISTS evento_responsable (
            contenido_id INT UNSIGNED NOT NULL PRIMARY KEY,
            nombre VARCHAR(120) NOT NULL DEFAULT '',
            email VARCHAR(160) NOT NULL DEFAULT '',
            organizacion VARCHAR(160) NOT NULL DEFAULT '',
            FOREIGN KEY (contenido_id) REFERENCES contenidos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    if ($v < 18) {
        if (!$pdo->query("SHOW COLUMNS FROM agenda_solicitudes LIKE 'jornada_de'")->fetch()) {
            try {
                $pdo->exec("ALTER TABLE agenda_solicitudes
                    ADD COLUMN jornada_de INT UNSIGNED NULL,
                    ADD COLUMN hora_inicio TIME NULL,
                    ADD COLUMN hora_fin TIME NULL,
                    ADD COLUMN jornadas_propuestas TEXT NULL,
                    ADD COLUMN envio_clave CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
                    ADD KEY ix_jornada_de (jornada_de),
                    ADD UNIQUE KEY uq_envio_clave (envio_clave)");
            } catch (PDOException $e) {
                // Otro primer acceso pudo completar el mismo ALTER atómico antes que este.
                if ((int)($e->errorInfo[1] ?? 0) !== 1060) throw $e;
                foreach (['jornada_de', 'hora_inicio', 'hora_fin', 'jornadas_propuestas', 'envio_clave'] as $columna) {
                    if (!$pdo->query("SHOW COLUMNS FROM agenda_solicitudes LIKE " . $pdo->quote($columna))->fetch()) throw $e;
                }
                if (!$pdo->query("SHOW INDEX FROM agenda_solicitudes WHERE Key_name='uq_envio_clave'")->fetch()) throw $e;
            }
        }
    }
    if ($v < 19) {
        if (!$pdo->query("SHOW COLUMNS FROM contenidos LIKE 'eliminado_en'")->fetch()) {
            try { $pdo->exec("ALTER TABLE contenidos ADD COLUMN eliminado_en DATETIME NULL, ADD COLUMN eliminado_por INT UNSIGNED NULL"); }
            catch (PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) !== 1060 || !$pdo->query("SHOW COLUMNS FROM contenidos LIKE 'eliminado_por'")->fetch()) throw $e;
            }
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS contenido_versiones (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contenido_id INT UNSIGNED NOT NULL,
            huella CHAR(64) NOT NULL, instantanea MEDIUMTEXT NOT NULL, medios TEXT NOT NULL,
            accion VARCHAR(40) NOT NULL, autor VARCHAR(120) NOT NULL, creada DATETIME NOT NULL,
            KEY ix_contenido (contenido_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS contenido_autoguardados (
            usuario_id INT UNSIGNED NOT NULL, token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            tipo VARCHAR(20) NOT NULL, contenido_id INT UNSIGNED NOT NULL DEFAULT 0, vista VARCHAR(12) NOT NULL DEFAULT '',
            campos MEDIUMTEXT NOT NULL, medios TEXT NOT NULL, consumido TINYINT NOT NULL DEFAULT 0,
            actualizado DATETIME NOT NULL, PRIMARY KEY (usuario_id,token),
            KEY ix_usuario_copias (usuario_id,consumido,tipo,actualizado)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    $pdo->prepare("REPLACE INTO agenda_meta (k, v) VALUES ('esquema', ?)")->execute([(string)ESQUEMA_VERSION]);
}

const ESTADOS = [
    'pendiente' => 'Pendiente',
    'info'      => 'Esperando respuesta',
    'propuesta' => 'Otra fecha propuesta',
    'aprobada'  => 'Aprobada',
    'rechazada' => 'Rechazada',
    'cancelada' => 'Cancelada',
];

function historial(int $solicitudId, string $tipo, string $texto, string $autor, ?int $usuarioId = null): void {
    db()->prepare("INSERT INTO agenda_historial (solicitud_id, tipo, texto, usuario_id, autor, creada) VALUES (?, ?, ?, ?, ?, NOW())")
        ->execute([$solicitudId, $tipo, $texto, $usuarioId, $autor]);
}

function url_base(): string {
    return rtrim(config()['url_base'] ?? 'https://culturasanbernardo.cl', '/');
}

/* Enlace para que la persona responda (propuesta o pedido de información). */
function enlace_persona(array $s): string {
    $t = $s['token_persona'];
    if (!$t) {
        $t = bin2hex(random_bytes(32));
        db()->prepare("UPDATE agenda_solicitudes SET token_persona = ? WHERE id = ?")->execute([$t, $s['id']]);
    }
    return url_base() . "/agendar/respuesta.php?id={$s['id']}&t={$t}";
}

/* Bloques de una solicitud, ordenados según la jornada. */
function bloques_validos($valor): array {
    $a = is_array($valor) ? $valor : (is_string($valor) ? explode(',', $valor) : []);
    if (!$a || count($a) > 3) return [];
    foreach ($a as $b) if (!is_string($b) || !isset(BLOQUES[$b])) return [];
    return array_values(array_intersect(array_keys(BLOQUES), $a));
}
function bloques_mascara(string $b): int {
    $m = 0;
    foreach (array_keys(BLOQUES) as $i => $k) if (in_array($k, bloques_validos($b), true)) $m |= 1 << $i;
    return $m;
}
function bloque_aprobado(string $fecha, string $bloque, int $excluirId = 0): bool {
    $st = db()->prepare("SELECT COUNT(*) FROM agenda_solicitudes WHERE fecha = ? AND estado = 'aprobada' AND ((bloque + 0) & ?) <> 0 AND id <> ?");
    $st->execute([$fecha, bloques_mascara($bloque), $excluirId]);
    return (int)$st->fetchColumn() > 0;
}
/* Los eventos externos no ocupan el recinto. Sin hora, se bloquea el día completo. */
function bloque_evento(string $fecha, string $bloque): bool {
    $st = db()->prepare("SELECT datos FROM contenidos WHERE tipo = 'evento' AND estado = 'publicado'");
    $min = static function (string $h): int { $p = explode(':', $h); return (int)$p[0] * 60 + (int)($p[1] ?? 0); };
    foreach ($st->fetchAll() as $fila) {
        $a = json_decode($fila['datos'], true) ?: [];
        if (($a['dia'] ?? '') !== $fecha || !empty($a['externa'])) continue;
        if (empty($a['hora'])) return true;
        $ini = $min($a['hora']); $fin = !empty($a['horaFin']) ? $min($a['horaFin']) : $ini + 120;
        foreach (bloques_validos($bloque) as $k) {
            $b = BLOQUES[$k];
            if ($ini < $min($b['hasta']) && $fin > $min($b['desde'])) return true;
        }
    }
    return false;
}
function horario_ocupado(string $fecha, string $bloque, int $excluirId = 0): bool {
    return bloque_aprobado($fecha, $bloque, $excluirId) || bloque_evento($fecha, $bloque);
}

function responder(array $datos, int $codigo = 200): void {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function fecha_valida(string $s): ?DateTimeImmutable {
    $f = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return ($f && $f->format('Y-m-d') === $s) ? $f : null;
}

function fecha_txt(string $iso): string {
    $dias = ['domingo','lunes','martes','miércoles','jueves','viernes','sábado'];
    $meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    $f = new DateTimeImmutable($iso);
    return $dias[(int)$f->format('w')] . ' ' . (int)$f->format('j') . ' de ' . $meses[(int)$f->format('n') - 1] . ' de ' . $f->format('Y');
}

function bloque_txt(string $b): string {
    $partes = [];
    foreach (bloques_validos($b) as $k) {
        $x = BLOQUES[$k]; $partes[] = "{$x['nombre']} ({$x['desde']} a {$x['hasta']} h)";
    }
    return implode(' · ', $partes);
}

/* ================= CORREOS =================
   Todos los correos del sitio usan la misma plantilla visual (cabecera negra con logo, franja roja, pie).
   - Si se llama enviar_correo() solo con texto, el texto se convierte automáticamente a la plantilla:
       · la primera línea «Hola …:» se destaca como saludo,
       · líneas «Etiqueta: valor» seguidas se muestran como ficha,
       · una línea que es solo un enlace se convierte en botón rojo,
       · líneas en MAYÚSCULAS se muestran como subtítulo rojo.
   - El newsletter arma su propio contenido con correo_plantilla(). */

const CF = "font-family:Arial,Helvetica,sans-serif;";
const CT = "font-family:'Arial Narrow','Helvetica Neue',Arial,sans-serif;";
const CORREO_IG = 'https://www.instagram.com/centroculturalprimerodemayo/';

function ch(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }

/* Saludo para correos automáticos a datos escritos por el público: si el nombre parece un enlace o correo, no se usa
   (evita que alguien use los formularios para enviar textos a terceros). */
function saludo_seguro(string $nombre): string {
    $n = trim($nombre);
    if ($n === '' || preg_match('~https?:|www\.|@|\.(com|cl|net|org|ru|xyz)~i', $n)) return 'Hola:';
    return 'Hola ' . mb_substr($n, 0, 60) . ':';
}

function correo_boton(string $url, string $texto): string {
    return '<tr><td style="padding:6px 32px 18px"><a href="' . ch($url) . '" style="display:inline-block;background:#e3000f;color:#ffffff;' . CT
        . 'font-size:15px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;text-decoration:none;padding:13px 24px">' . ch($texto) . '</a></td></tr>';
}

/* Plantilla común. $cuerpo son filas <tr> ya armadas (HTML seguro). $pieExtra: HTML seguro (ej. enlace de baja). */
function correo_plantilla(string $titulo, string $subtitulo, string $cuerpo, string $preheader = '', string $pieExtra = ''): string {
    $base = url_base();
    return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light"><title>' . ch($titulo) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#ececec">'
        . ($preheader !== '' ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . ch($preheader) . '</div>' : '')
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ececec"><tr><td align="center" style="padding:24px 10px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-collapse:collapse">'
        . '<tr><td style="background:#0b0b0b;padding:26px 32px"><table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . '<td width="64" valign="middle"><img src="' . ch($base) . '/img/logo-correo.png" width="56" height="56" alt="Centro Cultural Primero de Mayo" style="display:block;border:0"></td>'
        . '<td valign="middle" style="padding-left:14px;' . CT . 'font-weight:bold;text-transform:uppercase;line-height:20px">'
        . '<div style="color:#ffffff;font-size:18px;letter-spacing:1px">Centro Cultural</div><div style="color:#e3000f;font-size:15px;letter-spacing:3px">Primero de Mayo</div></td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="background:#e3000f;height:6px;line-height:6px;font-size:6px">&nbsp;</td></tr>'
        . '<tr><td style="padding:32px 32px 4px;' . CT . (mb_strlen($titulo) > 26 ? 'font-size:28px;line-height:32px;' : 'font-size:38px;line-height:40px;') . 'font-weight:bold;text-transform:uppercase;color:#111111">' . ch($titulo) . '</td></tr>'
        . ($subtitulo !== '' ? '<tr><td style="padding:0 32px 6px;' . CT . 'font-size:15px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;color:#e3000f">' . ch($subtitulo) . '</td></tr>' : '')
        . '<tr><td style="padding:10px 0 0"></td></tr>'
        . $cuerpo
        . '<tr><td style="padding:22px 0 0"></td></tr>'
        . '<tr><td style="background:#0b0b0b;padding:26px 32px;' . CF . 'font-size:13px;line-height:20px;color:#bbbbbb">'
        . '<div style="' . CT . 'color:#ffffff;font-weight:bold;text-transform:uppercase;letter-spacing:1px">Centro Cultural <span style="color:#e3000f">Primero de Mayo</span></div>'
        . '1º de Mayo 147, San Bernardo<br>'
        . '<a href="' . ch($base) . '" style="color:#ffffff">culturasanbernardo.cl</a> · <a href="' . CORREO_IG . '" style="color:#ffffff">Instagram</a> · <a href="mailto:' . REMITENTE . '" style="color:#ffffff">' . REMITENTE . '</a>'
        . ($pieExtra !== '' ? '<div style="margin-top:16px;font-size:11px;color:#888888">' . $pieExtra . '</div>' : '')
        . '</td></tr></table></td></tr></table></body></html>';
}

/* Texto de un botón según el destino del enlace. */
function correo_texto_boton(string $url): string {
    return match (true) {
        (str_contains($url, '/entrega/') || str_contains($url, '/m/')) => 'Subir material',
        str_contains($url, '/difusion/manual') => 'Descargar el manual de difusión',
        str_contains($url, '/difusion/') => 'Ver kit de difusión',
        str_contains($url, '/socio/activar.php') => 'Crear mi contraseña',
        str_contains($url, '/socio/') => 'Abrir en el panel',
        str_contains($url, '/agendar/respuesta.php') => 'Responder aquí',
        str_contains($url, '/agendar/') => 'Ver disponibilidad',
        str_contains($url, '/newsletter/baja.php') => 'Darme de baja',
        default => 'Abrir enlace',
    };
}

/* Convierte un correo de texto en la plantilla visual. */
function correo_desde_texto(string $asunto, string $texto): string {
    $titulo = trim(explode('·', $asunto)[0]);
    $lineas = preg_split('/\R/u', trim($texto));
    $html = '';
    $parrafo = [];
    $ficha = [];
    $cerrarParrafo = function () use (&$parrafo, &$html) {
        if (!$parrafo) return;
        $t = implode("\n", $parrafo);
        $t = preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#e3000f">$1</a>', nl2br(ch($t), false));
        $html .= '<tr><td style="padding:0 32px 14px;' . CF . 'font-size:16px;line-height:24px;color:#222222">' . $t . '</td></tr>';
        $parrafo = [];
    };
    $cerrarFicha = function () use (&$ficha, &$html) {
        if (!$ficha) return;
        $filas = '';
        foreach ($ficha as [$k, $v]) {
            $filas .= '<tr><td valign="top" style="padding:8px 12px;' . CF . 'font-size:12px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#777777;width:120px;border-bottom:1px solid #eeeeee">' . ch($k)
                . '</td><td style="padding:8px 12px;' . CF . 'font-size:15px;color:#111111;border-bottom:1px solid #eeeeee">' . nl2br(ch($v), false) . '</td></tr>';
        }
        $html .= '<tr><td style="padding:4px 32px 18px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;border-left:4px solid #e3000f;background:#f7f7f7">' . $filas . '</table></td></tr>';
        $ficha = [];
    };
    foreach ($lineas as $i => $l) {
        $l = rtrim($l);
        if ($l === '' || $l === '--') { $cerrarParrafo(); $cerrarFicha(); continue; }
        if ($i === 0 && preg_match('/^Hola\b.*:$/u', $l)) {
            $html .= '<tr><td style="padding:0 32px 14px;' . CF . 'font-size:17px;font-weight:bold;color:#111111">' . ch($l) . '</td></tr>';
            continue;
        }
        if (preg_match('~^\s*(https?://\S+)\s*$~', $l, $m)) { $cerrarParrafo(); $cerrarFicha(); $html .= correo_boton($m[1], correo_texto_boton($m[1])); continue; }
        if (preg_match('/^([A-ZÁÉÍÓÚÑa-záéíóúñ][\wÁÉÍÓÚÑáéíóúñ ]{1,24}):\s{1,}(\S.*)$/u', $l, $m) && !str_contains($m[1], 'http')) { $cerrarParrafo(); $ficha[] = [trim($m[1]), trim($m[2])]; continue; }
        if (mb_strlen($l) > 3 && $l === mb_strtoupper($l) && preg_match('/[A-ZÁÉÍÓÚÑ]{3}/u', $l) && !preg_match('/^[=\-•]/u', $l)) {
            $cerrarParrafo(); $cerrarFicha();
            $html .= '<tr><td style="padding:16px 32px 10px;' . CT . 'font-size:13px;font-weight:bold;letter-spacing:3px;text-transform:uppercase;color:#e3000f">★&nbsp;&nbsp;' . ch($l) . '</td></tr>';
            continue;
        }
        $cerrarFicha();
        $parrafo[] = $l;
    }
    $cerrarParrafo(); $cerrarFicha();
    return correo_plantilla($titulo, '', $html, mb_substr(preg_replace('/\s+/', ' ', $texto), 0, 120));
}

/* Envía un correo con la plantilla del centro (HTML + texto). Si no se entrega $html, se genera desde el texto. */
function enviar_correo(string $para, string $asunto, string $cuerpo, ?string $responderA = null, array $extra = [], ?string $html = null): bool {
    $remitente = REMITENTE;
    $html ??= correo_desde_texto($asunto, $cuerpo);
    $b = 'ccpm-' . bin2hex(random_bytes(12));
    $cab = [
        'From: =?UTF-8?B?' . base64_encode('Centro Cultural Primero de Mayo') . "?= <{$remitente}>",
        'MIME-Version: 1.0',
        "Content-Type: multipart/alternative; boundary=\"{$b}\"",
    ];
    $nl = "\r\n";
    $mensaje = "--{$b}{$nl}Content-Type: text/plain; charset=UTF-8{$nl}Content-Transfer-Encoding: quoted-printable{$nl}{$nl}" . quoted_printable_encode($cuerpo)
        . "{$nl}--{$b}{$nl}Content-Type: text/html; charset=UTF-8{$nl}Content-Transfer-Encoding: quoted-printable{$nl}{$nl}" . quoted_printable_encode($html)
        . "{$nl}--{$b}--{$nl}";
    if ($responderA && filter_var($responderA, FILTER_VALIDATE_EMAIL)) $cab[] = "Reply-To: {$responderA}";
    foreach ($extra as $linea) if (!preg_match('/[\r\n]/', $linea)) $cab[] = $linea;
    $ok = @mail($para, '=?UTF-8?B?' . base64_encode($asunto) . '?=', $mensaje, implode($nl, $cab), "-f{$remitente}");
    if (!$ok) error_log("correo: fallo enviando a {$para}");
    return $ok;
}

function limpiar(string $s, int $max): string {
    $s = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '');
    return mb_substr($s, 0, $max);
}

/* Convierte un título en identificador para la URL: «Afiches de lucha» → afiches-de-lucha */
function slug_de(string $t): string {
    $t = mb_strtolower(trim($t));
    $t = strtr($t, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','º'=>'','°'=>'']);
    $t = preg_replace('/[^a-z0-9]+/', '-', $t) ?? '';
    return trim(mb_substr($t, 0, 80), '-') ?: 'item';
}

/* Límite simple de uso por IP y acción (anti-abuso de formularios públicos). */
function limite_superado(string $accion, int $max, int $minutos): bool {
    $pdo = db();
    $clave = hash('sha256', $accion . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    if (random_int(1, 50) === 1) $pdo->exec("DELETE FROM limites WHERE creada < (NOW() - INTERVAL 2 DAY)");
    $st = $pdo->prepare("SELECT COUNT(*) FROM limites WHERE clave = ? AND creada > (NOW() - INTERVAL {$minutos} MINUTE)");
    $st->execute([$clave]);
    if ((int)$st->fetchColumn() >= $max) return true;
    $pdo->prepare("INSERT INTO limites (clave, creada) VALUES (?, NOW())")->execute([$clave]);
    return false;
}
