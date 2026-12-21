<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\FormShare;

/**
 * Política centralizada de acceso a formularios (RBAC + propiedad compartida).
 *
 * Niveles:
 *  - Propietario (`owner`) y `forms.manage_all` (admin): control total según sus
 *    permisos (`forms.edit_own`, `forms.delete_own`, `forms.export_own`, etc.).
 *  - Compartido como `editor` (usuario o grupo de roles): ver ficha, editar
 *    estructura/ajustes, ver respuestas/analítica/padrón, exportar y duplicar;
 *    NO puede eliminar/mover a papelera ni gestionar la compartición.
 *  - Compartido como `viewer` (usuario o grupo de roles): solo lectura de ficha,
 *    vista previa, respuestas, analítica y exportación; NO puede editar,
 *    publicar, cerrar, gestionar padrón, eliminar ni compartir.
 */
final class Access
{
    /** Nivel compartido efectivo del usuario actual sobre `$formId` (o null). */
    public static function shareLevel(?int $formId): ?string
    {
        if ($formId === null || $formId <= 0) {
            return null;
        }
        $uid = Auth::id();
        if ($uid === null || $uid <= 0) {
            return null;
        }
        return FormShare::effectiveLevel($formId, $uid);
    }

    /** Ver un formulario: dueño, alcance global o compartido (viewer/editor). */
    public static function canView(int $ownerId, ?int $formId = null): bool
    {
        if ((int) Auth::id() === $ownerId || Auth::can('forms.manage_all')) {
            return true;
        }
        return self::shareLevel($formId) !== null;
    }

    /** Editar/configurar un formulario (builder, publish, close, settings, padrón). */
    public static function canEdit(int $ownerId, ?int $formId = null): bool
    {
        if (self::ownWith($ownerId, 'forms.edit_own') || Auth::can('forms.manage_all')) {
            return true;
        }
        return self::shareLevel($formId) === FormShare::LEVEL_EDITOR;
    }

    /** Eliminar/mover a papelera un formulario: NUNCA concedido por compartición. */
    public static function canDelete(int $ownerId, ?int $formId = null): bool
    {
        return self::ownWith($ownerId, 'forms.delete_own') || Auth::can('forms.manage_all');
    }

    /** Gestionar quién tiene acceso compartido: solo propietario o admin. */
    public static function canShare(int $ownerId): bool
    {
        return (int) Auth::id() === $ownerId || Auth::can('forms.manage_all');
    }

    /** Exportar datos/estructura de un formulario (dueño, admin o compartido). */
    public static function canExport(int $ownerId, ?int $formId = null): bool
    {
        if (self::ownWith($ownerId, 'forms.export_own') || Auth::can('forms.manage_all')) {
            return true;
        }
        return self::shareLevel($formId) !== null;
    }

    /**
     * Leer el contenido de un formulario con un permiso concreto
     * (`analytics.view_own`, `responses.view_own`, `attachments.download_own`, ...),
     * o si fue compartido (viewer/editor).
     */
    public static function canReadOwn(int $ownerId, string $ownPermission, ?int $formId = null): bool
    {
        if (self::ownWith($ownerId, $ownPermission) || Auth::can('forms.manage_all')) {
            return true;
        }
        return self::shareLevel($formId) !== null;
    }

    private static function ownWith(int $ownerId, string $ownPermission): bool
    {
        return (int) Auth::id() === $ownerId && Auth::can($ownPermission);
    }
}
