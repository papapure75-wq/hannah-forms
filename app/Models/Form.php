<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;
use App\Core\Config;
use App\Core\Database;
use App\Services\FormSettings;

class Form
{
    private static function db(): Database
    {
        return Database::getInstance(Config::db());
    }

    /**
     * El dashboard se cachea (fase 5, rendimiento): cualquier mutación de un
     * formulario (alta, título, estado, borrado, duplicado, settings) o de sus
     * submissions invalida la caché entera de dashboards. Incluso si la
     * invalidación fallara, el TTL (60 s) se comería el error: no propaga.
     */
    public static function bumpDashboardCache(): void
    {
        try {
            Cache::forgetLike('dash:');
        } catch (\Throwable $e) {
        }
    }

    public static function create(int $userId, string $title, string $description = ''): int
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 190) {
            throw new \InvalidArgumentException('El título del formulario es requerido y debe tener máximo 190 caracteres.');
        }

        $base = self::slugify($title);
        $attempt = 0;

        while ($attempt < 3) {
            $slug = $attempt === 0 ? $base : $base . '-' . bin2hex(random_bytes(2));
            try {
                self::db()->execute(
                    'INSERT INTO forms (user_id, title, description, slug, status) VALUES (:user_id, :title, :description, :slug, :status)',
                    [
                        'user_id'     => $userId,
                        'title'       => $title,
                        'description' => $description,
                        'slug'        => $slug,
                        'status'      => 'draft',
                    ]
                );

                $id = self::db()->lastInsertId();
                self::bumpDashboardCache();
                return $id;
            } catch (\PDOException $e) {
                if (str_contains($e->getMessage(), 'slug') && $attempt < 2) {
                    $attempt++;
                    continue;
                }
                throw $e;
            }
        }

        // Fallback (no debería llegar)
        throw new \RuntimeException('No se pudo generar un slug único para el formulario.');
    }

    public static function uniqueSlug(string $title): string
    {
        $base = self::slugify($title);
        $slug = $base;
        $i = 1;

        while (self::db()->fetch('SELECT id FROM forms WHERE slug = :slug', ['slug' => $slug]) !== null) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }

    public static function normalizeSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        return trim($slug, '-');
    }

    public static function slugify(string $text): string
    {
        $slug = self::normalizeSlug($text);
        return $slug !== '' ? $slug : 'form-' . substr(bin2hex(random_bytes(4)), 0, 6);
    }

    public static function slugInUse(string $slug, ?int $excludeId = null): bool
    {
        $sql = 'SELECT id FROM forms WHERE slug = :slug';
        $params = ['slug' => $slug];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :id';
            $params['id'] = $excludeId;
        }
        return self::db()->fetch($sql . ' LIMIT 1', $params) !== null;
    }

    /**
     * @param bool $withFields cargar también los campos (Field::byForm); las
     *                         rutas que solo leen el contenedor (owner/permisos)
     *                         lo apagan para ahorrarse una query.
     */
    public static function find(int $id, bool $withFields = true): ?array
    {
        $form = self::db()->fetch(
            'SELECT f.*, u.name AS owner_name FROM forms f JOIN users u ON u.id = f.user_id WHERE f.id = :id AND f.deleted_at IS NULL',
            ['id' => $id]
        );
        if ($form === null) {
            return null;
        }
        $form['fields'] = $withFields ? Field::byForm($id) : [];
        return $form;
    }

    /**
     * Busca un formulario que se encuentra en la papelera (`deleted_at IS NOT NULL`).
     */
    public static function findTrashed(int $id): ?array
    {
        $form = self::db()->fetch(
            'SELECT f.*, u.name AS owner_name, du.name AS deleted_by_name
             FROM forms f
             JOIN users u ON u.id = f.user_id
             LEFT JOIN users du ON du.id = f.deleted_by
             WHERE f.id = :id AND f.deleted_at IS NOT NULL',
            ['id' => $id]
        );
        if ($form === null) {
            return null;
        }
        $form['original_slug'] = self::originalSlug((string) $form['slug']);
        return $form;
    }

    public static function findBySlug(string $slug): ?array
    {
        $form = self::db()->fetch(
            'SELECT f.*, u.name AS owner_name FROM forms f JOIN users u ON u.id = f.user_id WHERE f.slug = :slug AND f.deleted_at IS NULL',
            ['slug' => $slug]
        );
        if ($form === null) {
            return null;
        }
        $form['fields'] = Field::byForm((int) $form['id']);
        return $form;
    }

    /** Los cinco estados de `forms.status`, y la lista blanca del filtro. */
    public const STATUS = ['draft', 'in_review', 'published', 'closed', 'approved'];

    /** Filas por página del listado de formularios (dashboard y /admin/forms). */
    public const POR_PAGINA = 12;

    /**
     * Los cuatro órdenes del desplegable. Las claves son las de `<option
     * value>` del `dashSort`, así que quien llame a esto no puede inventarse
     * una quinta por un `match` sin default.
     */
    public const ORDENES = ['updated', 'alpha', 'subs', 'activity'];

    /**
     * M2 — Una página del listado de formularios, con su total.
     *
     * Antes `byUser()`/`all()` devolvían el alcance entero y el `LIMIT` era de
     * cliente: con doscientos formularios la página pintaba doscientas tarjetas
     * para mostrar nueve, y la subconsulta de `submissions` agregaba la tabla
     * entera en cada consulta. Aquí son DOS consultas porque el agregado va
     * sobre los ids de la página y no sobre el alcance: la segunda solo cuenta
     * las respuestas de los doce formularios que se van a pintar.
     *
     * `$filtros` acepta `q` (texto), `estado` (uno de `STATUS`) y `orden` (uno
     * de `ORDENES`). Un filtro desconocido se ignora en vez de romper: quien lo
     * manda es la URL.
     *
     * El `id` como segundo criterio de orden no es decoración: `ORDER BY
     * updated_at DESC` solo sobre una columna que se empata deja la frontera
     * entre páginas indeterminada, y con ella un formulario que aparece en dos
     * páginas o en ninguna al paginar. Lo mismo con dos títulos iguales.
     */
    public static function page(int $userId, bool $scopeAll, array $filtros = [], int $page = 1, ?int $porPagina = null): array
    {
        $db = self::db();
        $porPagina = max(1, min(60, $porPagina ?? self::POR_PAGINA));
        $page = max(1, $page);

        [$where, $params] = self::whereListado($userId, $scopeAll, $filtros);

        $row = $db->fetch("SELECT COUNT(*) AS c FROM forms f WHERE 1 = 1$where", $params);
        $total = (int) ($row['c'] ?? 0);
        $pages = max(1, (int) ceil($total / $porPagina));
        // Una página de la URL por encima del final se recorta a la última en
        // vez de pintar un grid vacío: con el filtro puesto es el caso normal
        // (filtrar deja menos filas que las que había).
        $page = min($page, $pages);

        $orden = self::orderBy($filtros['orden'] ?? 'updated');
        $ids = $db->fetchAll(
            "SELECT f.id FROM forms f WHERE 1 = 1$where ORDER BY $orden LIMIT $porPagina OFFSET " . (($page - 1) * $porPagina),
            $params
        );
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $ids);

        return [
            'items'     => $ids === [] ? [] : self::rowsDeListado($db, $ids, $orden),
            'total'     => $total,
            'page'      => $page,
            'pages'     => $pages,
            'per_page'  => $porPagina,
        ];
    }

    /**
     * Las cuentas de las tarjetas del dashboard, del alcance entero y **sin
     * filtros**: son datos de la instalación («publicados: 12»), no de lo que
     * hay en pantalla. Por eso van en su propia consulta y no se derivan de la
     * página — derivarlas de la página hacía que en la segunda apareciera
     * «Total 12» con doce tarjetas pero solo las de la primera.
     */
    public static function counts(int $userId, bool $scopeAll): array
    {
        $db = self::db();
        if ($scopeAll) {
            $activeCond = '';
            $activeParams = [];
            $trashCond = '';
            $trashParams = [];
        } else {
            $activeCond = ' AND (f.user_id = :u_own OR EXISTS ('
                . 'SELECT 1 FROM form_shares fs WHERE fs.form_id = f.id AND ('
                . 'fs.user_id = :u_sh1 OR fs.group_id IN ('
                . 'SELECT rgu.group_id FROM role_group_users rgu WHERE rgu.user_id = :u_sh2'
                . '))))';
            $activeParams = ['u_own' => $userId, 'u_sh1' => $userId, 'u_sh2' => $userId];
            $trashCond = ' AND f.user_id = :user_id';
            $trashParams = ['user_id' => $userId];
        }

        $row = $db->fetch(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(f.status = 'draft'), 0) AS draft,
                    COALESCE(SUM(f.status = 'in_review'), 0) AS in_review,
                    COALESCE(SUM(f.status = 'published'), 0) AS published,
                    COALESCE(SUM(f.status = 'closed'), 0) AS closed,
                    COALESCE(SUM(f.status = 'approved'), 0) AS approved
             FROM forms f
             WHERE f.deleted_at IS NULL$activeCond",
            $activeParams
        ) ?? [];

        // COUNT por estado y no COUNT con WHERE: seis escaneos del índice
        // `idx_forms_user_status` para sacar una fila.
        $stats = ['submissions' => 0, 'trashed' => 0];
        foreach (self::STATUS as $estado) {
            $stats[$estado] = (int) ($row[$estado] ?? 0);
        }
        $stats['total'] = (int) ($row['total'] ?? 0);

        $row = $db->fetch(
            'SELECT COUNT(*) AS c FROM submissions s JOIN forms f ON f.id = s.form_id WHERE f.deleted_at IS NULL' . $activeCond,
            $activeParams
        );
        $stats['submissions'] = (int) ($row['c'] ?? 0);

        $trashRow = $db->fetch(
            'SELECT COUNT(*) AS c FROM forms f WHERE f.deleted_at IS NOT NULL' . $trashCond,
            $trashParams
        );
        $stats['trashed'] = (int) ($trashRow['c'] ?? 0);

        return $stats;
    }

    /** El WHERE del listado, con los filtros ya validados. */
    private static function whereListado(int $userId, bool $scopeAll, array $filtros): array
    {
        $where = ' AND f.deleted_at IS NULL';
        $params = [];

        $propiedad = (string) ($filtros['propiedad'] ?? '');
        if ($propiedad === 'mine') {
            $where .= ' AND f.user_id = :user_id';
            $params['user_id'] = $userId;
        } elseif ($propiedad === 'shared') {
            $where .= ' AND f.user_id <> :sh_excl AND EXISTS ('
                . 'SELECT 1 FROM form_shares fs WHERE fs.form_id = f.id AND ('
                . 'fs.user_id = :sh_u1 OR fs.group_id IN ('
                . 'SELECT rgu.group_id FROM role_group_users rgu WHERE rgu.user_id = :sh_u2'
                . ')))';
            $params['sh_excl'] = $userId;
            $params['sh_u1'] = $userId;
            $params['sh_u2'] = $userId;
        } elseif (!$scopeAll) {
            $where .= ' AND (f.user_id = :user_id OR EXISTS ('
                . 'SELECT 1 FROM form_shares fs WHERE fs.form_id = f.id AND ('
                . 'fs.user_id = :sh_u1 OR fs.group_id IN ('
                . 'SELECT rgu.group_id FROM role_group_users rgu WHERE rgu.user_id = :sh_u2'
                . '))))';
            $params['user_id'] = $userId;
            $params['sh_u1'] = $userId;
            $params['sh_u2'] = $userId;
        }

        $carpeta = (string) ($filtros['carpeta'] ?? '');
        if ($carpeta === 'none') {
            $where .= ' AND f.folder_id IS NULL';
        } elseif (ctype_digit($carpeta) && (int) $carpeta > 0) {
            $where .= ' AND f.folder_id = :folder_id';
            $params['folder_id'] = (int) $carpeta;
        }

        $etiqueta = (string) ($filtros['etiqueta'] ?? '');
        if (ctype_digit($etiqueta) && (int) $etiqueta > 0) {
            $where .= ' AND EXISTS (SELECT 1 FROM form_tag_pivot ftp WHERE ftp.form_id = f.id AND ftp.tag_id = :tag_id)';
            $params['tag_id'] = (int) $etiqueta;
        }

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            // Un solo marcador con el `CONCAT`, no dos `LIKE` con `:q`
            // repetido: `Database` va con `ATTR_EMULATE_PREPARES = false` y un
            // marcador repetido lanza HY093. Y así busca sobre título y
            // descripción a la vez, que es lo que hacía el buscador de cliente
            // (`data-title` era los dos textos juntos).
            //
            // El `%` y el `_` de lo que se escribe son texto, comodines. Sin
            // escaparlos, buscar «100%» devuelve el alcance entero y parece que
            // el buscador está roto.
            $where .= ' AND CONCAT(f.title, " ", f.description) LIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }

        $estado = (string) ($filtros['estado'] ?? '');
        if (in_array($estado, self::STATUS, true)) {
            $where .= ' AND f.status = :estado';
            $params['estado'] = $estado;
        }

        return [$where, $params];
    }

    /**
     * El `ORDER BY` como fragmento de SQL, con el `id` de desempate.
     *
     * `subs` y `activity` necesitan un valor por formulario, así que van como
     * subconsulta correlacionada: con `idx_submissions_form_finished` cada una es
     * una búsqueda en el índice, no un escaneo. Y las dos se usan en el listado
     * **y** en la página de filas con el mismo texto, para que el orden de lo
     * pintado sea el que pidió la persona y no el que saliera de un array.
     */
    private static function orderBy(string $orden): string
    {
        return match ($orden) {
            'alpha'    => 'f.title ASC, f.id ASC',
            'subs'     => '(SELECT COUNT(*) FROM submissions s WHERE s.form_id = f.id) DESC, f.id DESC',
            'activity' => '(SELECT MAX(s.finished_at) FROM submissions s WHERE s.form_id = f.id) DESC, f.id DESC',
            default    => 'f.updated_at DESC, f.id DESC',
        };
    }

    /**
     * Las filas de los ids de la página, con su conteo de respuestas.
     *
     * Los marcadores van numerados y **por juego**: `:c0, :c1…` para el `IN` del
     * agregado y `:w0, :w1…` para el `WHERE`, aunque valgan lo mismo. Es el
     * motivo por el que `Database` (con `ATTR_EMULATE_PREPARES = false`) lanza
     * HY093 ante un marcador repetido, y por el que `Answer::marcadoresDeCampos()`
     * también los numera.
     */
    private static function rowsDeListado(Database $db, array $ids, string $orden): array
    {
        $phCount = implode(', ', array_map(
            static fn (int $id, int $i): string => ':c' . $i,
            $ids,
            array_keys($ids)
        ));
        $phWhere = implode(', ', array_map(
            static fn (int $id, int $i): string => ':w' . $i,
            $ids,
            array_keys($ids)
        ));
        $params = [];
        foreach ($ids as $i => $id) {
            $params['c' . $i] = $id;
            $params['w' . $i] = $id;
        }

        return $db->fetchAll(
            "SELECT f.*, u.name AS owner_name,
                    ff.name AS folder_name, ff.color AS folder_color,
                    COALESCE(sc.c, 0) AS submissions_count,
                    COALESCE(sc.last_at, '') AS last_submission_at
             FROM forms f
             JOIN users u ON u.id = f.user_id
             LEFT JOIN form_folders ff ON ff.id = f.folder_id
             LEFT JOIN (
                SELECT s.form_id, COUNT(*) AS c, MAX(s.finished_at) AS last_at
                FROM submissions s
                WHERE s.form_id IN ($phCount)
                GROUP BY s.form_id
             ) sc ON sc.form_id = f.id
             WHERE f.id IN ($phWhere)
             ORDER BY $orden",
            $params
        );
    }

    public static function update(int $id, string $title, string $description, string $status = 'draft', ?string $slug = null): void
    {
        $set = 'title = :title, description = :description, status = :status';
        $params = ['id' => $id, 'title' => $title, 'description' => $description, 'status' => $status];

        if ($slug !== null) {
            $slug = self::normalizeSlug($slug);
            if ($slug === '' || mb_strlen($slug) > 190) {
                throw new \InvalidArgumentException('La URL pública debe tener entre 1 y 190 caracteres.');
            }
            if (self::slugInUse($slug, $id)) {
                throw new \RuntimeException('Ya existe otro formulario con esa URL pública.');
            }
            $set .= ', slug = :slug';
            $params['slug'] = $slug;
        }

        try {
            self::db()->execute('UPDATE forms SET ' . $set . ' WHERE id = :id', $params);
        } catch (\PDOException $e) {
            if ($slug !== null && str_contains($e->getMessage(), 'slug')) {
                throw new \RuntimeException('Ya existe otro formulario con esa URL pública.', 0, $e);
            }
            throw $e;
        }
        self::bumpDashboardCache();
    }

    /**
     * Página de formularios en la papelera (`deleted_at IS NOT NULL`), con su
     * conteo de respuestas preservadas y datos de eliminación.
     */
    public static function trashedPage(int $userId, bool $scopeAll, array $filtros = [], int $page = 1, ?int $porPagina = null): array
    {
        $db = self::db();
        $porPagina = max(1, min(60, $porPagina ?? self::POR_PAGINA));
        $page = max(1, $page);

        $where = ' AND f.deleted_at IS NOT NULL';
        $params = [];
        if (!$scopeAll) {
            $where .= ' AND f.user_id = :user_id';
            $params['user_id'] = $userId;
        }

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND CONCAT(f.title, " ", COALESCE(f.description, "")) LIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }

        $row = $db->fetch("SELECT COUNT(*) AS c FROM forms f WHERE 1 = 1$where", $params);
        $total = (int) ($row['c'] ?? 0);
        $pages = max(1, (int) ceil($total / $porPagina));
        $page = min($page, $pages);

        $ids = $db->fetchAll(
            "SELECT f.id FROM forms f WHERE 1 = 1$where ORDER BY f.deleted_at DESC, f.id DESC LIMIT $porPagina OFFSET " . (($page - 1) * $porPagina),
            $params
        );
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $ids);

        if ($ids === []) {
            return [
                'items'    => [],
                'total'    => $total,
                'page'     => $page,
                'pages'    => $pages,
                'per_page' => $porPagina,
            ];
        }

        $phCount = implode(', ', array_map(static fn (int $id, int $i): string => ':c' . $i, $ids, array_keys($ids)));
        $phWhere = implode(', ', array_map(static fn (int $id, int $i): string => ':w' . $i, $ids, array_keys($ids)));
        $rowParams = [];
        foreach ($ids as $i => $id) {
            $rowParams['c' . $i] = $id;
            $rowParams['w' . $i] = $id;
        }

        $items = $db->fetchAll(
            "SELECT f.*, u.name AS owner_name, du.name AS deleted_by_name,
                    COALESCE(sc.c, 0) AS submissions_count,
                    COALESCE(sc.last_at, '') AS last_submission_at
             FROM forms f
             JOIN users u ON u.id = f.user_id
             LEFT JOIN users du ON du.id = f.deleted_by
             LEFT JOIN (
                SELECT s.form_id, COUNT(*) AS c, MAX(s.finished_at) AS last_at
                FROM submissions s
                WHERE s.form_id IN ($phCount)
                GROUP BY s.form_id
             ) sc ON sc.form_id = f.id
             WHERE f.id IN ($phWhere)
             ORDER BY f.deleted_at DESC, f.id DESC",
            $rowParams
        );

        foreach ($items as &$item) {
            $item['original_slug'] = self::originalSlug((string) ($item['slug'] ?? ''));
        }
        unset($item);

        return [
            'items'    => $items,
            'total'    => $total,
            'page'     => $page,
            'pages'    => $pages,
            'per_page' => $porPagina,
        ];
    }

    /**
     * IDs de formularios en papelera propiedad exclusiva de `$userId` (para
     * «Vaciar papelera» sin tocar formularios ajenos).
     *
     * @return array<int, int>
     */
    public static function trashedIdsForUser(int $userId): array
    {
        $rows = self::db()->fetchAll(
            'SELECT id FROM forms WHERE user_id = :uid AND deleted_at IS NOT NULL ORDER BY id ASC',
            ['uid' => $userId]
        );
        return array_map(static fn (array $r): int => (int) $r['id'], $rows);
    }

    /**
     * Recupera el slug original quitando el prefijo interno de papelera
     * (`__trash_{id}__`) si está presente.
     */
    public static function originalSlug(string $slug): string
    {
        return (string) preg_replace('/^__trash_\d+__/', '', $slug);
    }

    /**
     * Mueve un formulario activo a la papelera (soft delete).
     *
     * Libera el slug original prefijándolo con `__trash_{id}__` para que otro
     * formulario pueda reutilizar la URL pública mientras este permanece en la
     * papelera; al restaurar se intenta recuperar el slug original y, si hubo
     * colisión, se genera uno único (`<slug>-restaurado`).
     */
    public static function softDelete(int $id, ?int $deletedBy = null): bool
    {
        $db = self::db();
        $row = $db->fetch('SELECT id, slug FROM forms WHERE id = :id AND deleted_at IS NULL', ['id' => $id]);
        if ($row === null) {
            return false;
        }

        $origSlug = self::originalSlug((string) $row['slug']);
        $trashSlug = mb_substr('__trash_' . $id . '__' . $origSlug, 0, 190);

        $db->execute(
            'UPDATE forms SET deleted_at = UTC_TIMESTAMP(), deleted_by = :by, slug = :slug WHERE id = :id AND deleted_at IS NULL',
            ['id' => $id, 'by' => $deletedBy, 'slug' => $trashSlug]
        );
        self::bumpDashboardCache();
        return true;
    }

    /**
     * Restaura un formulario de la papelera.
     *
     * @return array{id:int,slug:string,original_slug:string,slug_changed:bool}|null
     */
    public static function restore(int $id): ?array
    {
        $db = self::db();
        $row = $db->fetch('SELECT id, slug FROM forms WHERE id = :id AND deleted_at IS NOT NULL', ['id' => $id]);
        if ($row === null) {
            return null;
        }

        $originalSlug = self::originalSlug((string) $row['slug']);
        if ($originalSlug === '') {
            $originalSlug = 'form-' . $id;
        }

        $newSlug = $originalSlug;
        $slugChanged = false;

        if (self::slugInUse($newSlug, $id)) {
            $slugChanged = true;
            $base = mb_substr($originalSlug, 0, 175) . '-restaurado';
            $candidate = $base;
            $i = 2;
            while (self::slugInUse($candidate, $id)) {
                $candidate = mb_substr($base, 0, 180) . '-' . $i++;
            }
            $newSlug = $candidate;
        }

        $db->execute(
            'UPDATE forms SET deleted_at = NULL, deleted_by = NULL, slug = :slug, updated_at = NOW() WHERE id = :id AND deleted_at IS NOT NULL',
            ['id' => $id, 'slug' => $newSlug]
        );
        self::bumpDashboardCache();

        return [
            'id'            => $id,
            'slug'          => $newSlug,
            'original_slug' => $originalSlug,
            'slug_changed'  => $slugChanged,
        ];
    }

    public static function delete(int $id): void
    {
        self::db()->execute('DELETE FROM forms WHERE id = :id', ['id' => $id]);
        self::bumpDashboardCache();
    }

    /**
     * Duplica un formulario (P7): copia los metadatos y los settings tal cual,
     * los campos con sus opciones/validaciones/lógica (remapeando parent_id a
     * los ids nuevos) y queda en estado draft con slug único. No copia
     * respuestas.
     */
    public static function duplicate(int $id): int
    {
        return \App\Services\FormCloneService::clone($id, null, null);
    }

    /**
     * El texto de la insignia, con el guion bajo RAIDO y sin inventar.
     *
     * Estaba en tres vistas como `ucfirst($form['status'])` y eso escribe
     * «In_review» (con guion bajo) en el listado y en la ficha, que es lo que
     * se ve de un formulario en cola. Vive aquí para que las tres no vuelvan a
     * separarse: la clase CSS sigue siendo `app-status-<status>` sin traducir
     * (la que le pone el color), y el texto es de las vistas.
     */
    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'draft'     => 'Borrador',
            'in_review' => 'En revisión',
            'published' => 'Publicado',
            'closed'    => 'Cerrado',
            'approved'  => 'Aprobado',
            default     => ucfirst($status),
        };
    }

    public static function setStatus(int $id, string $status): void
    {
        self::db()->execute('UPDATE forms SET status = :status WHERE id = :id', ['id' => $id, 'status' => $status]);
        self::bumpDashboardCache();
    }

    /** Asigna o quita (`null`) la carpeta de un formulario. */
    public static function setFolder(int $id, ?int $folderId): void
    {
        self::db()->execute(
            'UPDATE forms SET folder_id = :fid WHERE id = :id',
            ['id' => $id, 'fid' => ($folderId !== null && $folderId > 0) ? $folderId : null]
        );
        self::bumpDashboardCache();
    }

    /**
     * Incrementa la versión de estructura (`schema_version`) y registra la
     * marca UTC de actualización (`schema_updated_at`).
     */
    public static function bumpSchemaVersion(int $id): int
    {
        $db = self::db();
        $db->execute(
            'UPDATE forms SET schema_version = schema_version + 1, schema_updated_at = UTC_TIMESTAMP() WHERE id = :id',
            ['id' => $id]
        );
        $row = $db->fetch('SELECT schema_version FROM forms WHERE id = :id', ['id' => $id]);
        self::bumpDashboardCache();
        return (int) ($row['schema_version'] ?? 1);
    }

    // ---- F3: revisión/aprobación ----

    /**
     * F3 — Lleva el formulario a `in_review`.
     *
     * Borra la aprobación anterior (`reviewed_at`/`reviewed_by`) porque si un
     * formulario ya publicado se vuelve a mandar a revisión, su aprobación es
     * de una versión que ya no existe: dejarla pondría "aprobado por X" sobre un
     * contenido que nadie miró.
     */
    public static function submitForReview(int $id, ?int $actorId = null): void
    {
        $db = self::db();
        $db->transaccionar(static function () use ($db, $id, $actorId): void {
            $db->execute(
                "UPDATE forms
                 SET status = 'in_review',
                     review_requested_at = UTC_TIMESTAMP(),
                     reviewed_at = NULL,
                     reviewed_by = NULL
                 WHERE id = :id",
                ['id' => $id]
            );
            FormReview::record($id, 'submitted', $actorId);
        });
        self::bumpDashboardCache();
    }

    /**
     * F3 — Aprueba el formulario. Deja constancia de QUIÉN y CUÁNDO, que es lo
     * que convierte la revisión en una traza y no en un clic anónimo.
     *
     * Deja el formulario en `approved`, NO en `published`: aprobar es «esto se
     * puede publicar», no «esto está publicado». Publicar es el paso siguiente
     * y lo da el dueño (`FormController::publish()`), que es quien decide
     * CUÁNDO sale al público. Sin esta parada, una aprobación con semanas de
     * antelación publicaba sola y el dueño no tenía forma de sujetarla.
     */
    public static function approve(int $id, int $reviewerId): void
    {
        $db = self::db();
        $db->transaccionar(static function () use ($db, $id, $reviewerId): void {
            $db->execute(
                "UPDATE forms
                 SET status = 'approved',
                     reviewed_at = UTC_TIMESTAMP(),
                     reviewed_by = :by
                 WHERE id = :id",
                ['id' => $id, 'by' => $reviewerId]
            );
            FormReview::record($id, 'approved', $reviewerId);
        });
        self::bumpDashboardCache();
    }

    /**
     * F3 — Devuelve el formulario a `draft` sin publicarlo.
     *
     * Lo usan el «Devolver» del revisor (`ReviewController::returnDraft`) y el
     * guardado de las tres puertas de edición con revisión activa
     * (`BuilderController::saveStructure`, `FormController::update`,
     * `updateSettings`): en todas, `draft` significa «fuera de la cola y sin
     * aprobación» — `review_requested_at` se borra, y también `reviewed_at`/
     * `reviewed_by`, porque una aprobación sobre contenido editado es de otra
     * cosa. Si había aprobación, deja un evento `invalidated` en
     * `form_reviews` (T8) para que el historial muestre que se perdió y por
     * qué puerta; una devolución sin aprobación previa no inventa ese evento.
     */
    public static function returnToDraft(int $id, ?int $actorId = null): void
    {
        $db = self::db();
        $db->transaccionar(static function () use ($db, $id, $actorId): void {
            $row = $db->fetch('SELECT reviewed_at FROM forms WHERE id = :id', ['id' => $id]);
            $teniaAprobacion = $row !== null && $row['reviewed_at'] !== null;

            $db->execute(
                "UPDATE forms
                 SET status = 'draft',
                     review_requested_at = NULL,
                     reviewed_at = NULL,
                     reviewed_by = NULL
                 WHERE id = :id",
                ['id' => $id]
            );

            if ($teniaAprobacion) {
                FormReview::record($id, 'invalidated', $actorId);
            }
        });
        self::bumpDashboardCache();
    }

    public static function returnToDraftByReviewer(int $id, int $reviewerId, ?string $reason = null): void
    {
        $db = self::db();
        $db->transaccionar(static function () use ($db, $id, $reviewerId, $reason): void {
            $db->execute(
                "UPDATE forms
                 SET status = 'draft',
                     review_requested_at = NULL,
                     reviewed_at = NULL,
                     reviewed_by = NULL
                 WHERE id = :id",
                ['id' => $id]
            );
            FormReview::record($id, 'returned', $reviewerId, $reason);
        });
        self::bumpDashboardCache();
    }

    /**
     * F3 — Formularios esperando revisión, del más antiguo al más reciente.
     *
     * Lo primero que se ordena por `review_requested_at` es "más antiguo", y
     * no "más nuevo", porque la pregunta de quien revisa es «¿qué lleva más
     * tiempo parado?». Un NULL (filararía de un `status` cambiado a mano)
     * queda el último con `IS NULL` al final en MySQL: se ordenan al final en
     * vez de construed como los más antiguos.
     *
     * @return array<int,array>
     */
    public static function pendingReviews(): array
    {
        return self::db()->fetchAll(
            "SELECT f.id, f.title, f.description, f.slug, f.status, f.review_requested_at,
                    u.name AS owner_name, u.email AS owner_email
             FROM forms f
             JOIN users u ON u.id = f.user_id
             WHERE f.status = 'in_review' AND f.deleted_at IS NULL
             ORDER BY f.review_requested_at IS NULL, f.review_requested_at ASC, f.id ASC"
        );
    }

    /**
     * F3/T8 — Historial completo de la revisión de un formulario.
     *
     * La fuente es `form_reviews`: incluye envíos, aprobaciones, devoluciones y
     * aprobaciones invalidadas por una edición. La proyección de `forms` sigue
     * existiendo para las consultas rápidas, pero no puede contar esta historia.
     *
     * @return array<int,array{action:string,reason:?string,created_at:string,actor_id:?int,actor_name:?string}>
     */
    public static function reviewTrail(int $id): array
    {
        return FormReview::forForm($id);
    }

    public static function submissionCount(int $formId): int
    {
        $row = self::db()->fetch('SELECT COUNT(*) AS c FROM submissions WHERE form_id = :id', ['id' => $formId]);
        return (int) ($row['c'] ?? 0);
    }

    /**
     * Settings del formulario normalizados (nunca null; si no hay JSON usa defaults).
     */
    public static function settings(int $id): array
    {
        $row = self::db()->fetch('SELECT settings FROM forms WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            return FormSettings::defaults();
        }

        return self::settingsFrom($row);
    }

    /**
     * Normaliza los settings de una fila YA cargada (la de `find()`,
     * `findBySlug()`, etc.), sin volver a consultar.
     *
     * Existe porque `find()` hace `SELECT f.*`, o sea que ya trae la columna
     * `settings`: pedirla otra vez con `settings($id)` es una consulta de más
     * por petición, y encima vuelve a pagar el `FormSettings::normalize()`,
     * que no es trivial (recorta y pasa por lista blanca un puñado de bloques).
     *
     * La normalización vive en un solo sitio para que el "settings ya
     * normalizado" sea el mismo venga de donde venga: una fila guardada antes
     * de que existiera un ajuste de la whitelist tiene que salir igual por
     * aquí que por `settings($id)`.
     */
    public static function settingsFrom(array $form): array
    {
        $raw = json_decode((string) ($form['settings'] ?? ''), true);

        return FormSettings::normalize(is_array($raw) ? $raw : []);
    }

    /**
     * Persiste los settings normalizados. El JSON ya sanitizado por FormSettings.
     */
    public static function saveSettings(int $id, array $settings): void
    {
        $normalized = FormSettings::normalize($settings);
        self::db()->execute(
            'UPDATE forms SET settings = :settings, updated_at = NOW() WHERE id = :id',
            ['id' => $id, 'settings' => json_encode($normalized, JSON_UNESCAPED_UNICODE)]
        );
        self::bumpDashboardCache();
    }

    // ---- Borrador de la estructura del builder (modelo Elementor, migración 0020) ----

    /**
     * Guarda el payload del builder como BORRADOR (lo que el autosave escribe).
     *
     * No toca `fields` (la estructura viva) ni el `status`: escribir ahí era lo
     * que hacía que un autosave re-encolara la revisión en cada tic. El commit
     * real es `BuilderController::saveStructure`, que además limpia el borrador.
     */
    public static function saveDraft(int $id, array $payload): void
    {
        self::db()->execute(
            'UPDATE forms SET builder_draft = :draft, builder_draft_at = UTC_TIMESTAMP() WHERE id = :id',
            ['id' => $id, 'draft' => json_encode($payload, JSON_UNESCAPED_UNICODE)]
        );
    }

    /** El borrador decodificado, o `null` si no hay (NULL o JSON inválido). */
    public static function draft(int $id): ?array
    {
        $row = self::db()->fetch('SELECT builder_draft FROM forms WHERE id = :id', ['id' => $id]);
        if ($row === null || $row['builder_draft'] === null || $row['builder_draft'] === '') {
            return null;
        }

        $decoded = json_decode((string) $row['builder_draft'], true);

        return is_array($decoded) ? $decoded : null;
    }

    /** Limpia el borrador (tras un commit o un envío a revisión). */
    public static function clearDraft(int $id): void
    {
        self::db()->execute(
            'UPDATE forms SET builder_draft = NULL, builder_draft_at = NULL WHERE id = :id',
            ['id' => $id]
        );
    }
}