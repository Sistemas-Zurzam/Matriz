<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Respuesta del abogado a un requisito de cumplimiento para una empresa. El sistema no califica el cumplimiento por sí mismo. */
class ChecklistLegal extends Model
{
    public const REQUISITOS = [
        'Contratos de trabajo por escrito y registrados', 'Altas y bajas en T-Registro al día', 'Planilla electrónica (PLAME) presentada', 'Boletas de pago entregadas',
        'CTS y gratificaciones pagadas en fecha', 'Registro de control de asistencia', 'Seguro Vida Ley y SCTR vigentes', 'Reglamento interno y políticas obligatorias',
        'Comité o supervisor de seguridad y salud', 'Contratos de locación revisados (sin subordinación)', 'Licencia de funcionamiento vigente', 'Libros societarios al día',
    ];

    public const RESPUESTAS = ['Por revisar', 'Cumple', 'Cumple parcialmente', 'No cumple', 'No aplica'];

    protected $table = 'checklist_legal';

    protected $guarded = ['id'];
}
