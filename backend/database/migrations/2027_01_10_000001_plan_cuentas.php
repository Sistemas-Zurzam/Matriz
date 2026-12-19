<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Plan de cuentas (base PCGE a 2 dígitos, editable): sugiere la cuenta al registrar y completa su clasificación. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_cuentas', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 20)->unique();
            $t->string('nombre');
            $t->string('ambito', 12);                          // Balance | Resultados
            $t->string('grupo_contable', 12)->nullable();      // Activo | Pasivo | Patrimonio (ambito Balance)
            $t->string('clasificacion', 30)->nullable();       // línea del estado de resultados (ambito Resultados)
            $t->string('naturaleza', 10)->nullable();          // Deudor | Acreedor
            $t->boolean('activa')->default(true);
            $t->string('estado', 20)->default('Registrado')->index();
            $t->string('sustento')->nullable();
            $t->string('sustento_archivo')->nullable();
            $t->string('sustento_nombre')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $ahora = now();
        $b = fn ($c, $n, $g, $nat) => [$c, $n, 'Balance', $g, null, $nat];
        $r = fn ($c, $n, $cl, $nat) => [$c, $n, 'Resultados', null, $cl, $nat];
        $filas = [
            $b('10', 'Efectivo y equivalentes de efectivo', 'Activo', 'Deudor'), $b('12', 'Cuentas por cobrar comerciales — terceros', 'Activo', 'Deudor'),
            $b('13', 'Cuentas por cobrar comerciales — relacionadas', 'Activo', 'Deudor'), $b('14', 'Cuentas por cobrar al personal, accionistas y directores', 'Activo', 'Deudor'),
            $b('16', 'Cuentas por cobrar diversas — terceros', 'Activo', 'Deudor'), $b('17', 'Cuentas por cobrar diversas — relacionadas', 'Activo', 'Deudor'),
            $b('18', 'Servicios y otros contratados por anticipado', 'Activo', 'Deudor'), $b('20', 'Mercaderías', 'Activo', 'Deudor'), $b('21', 'Productos terminados', 'Activo', 'Deudor'),
            $b('24', 'Materias primas', 'Activo', 'Deudor'), $b('25', 'Materiales auxiliares, suministros y repuestos', 'Activo', 'Deudor'), $b('33', 'Inmuebles, maquinaria y equipo', 'Activo', 'Deudor'),
            $b('34', 'Intangibles', 'Activo', 'Deudor'), $b('37', 'Activo diferido', 'Activo', 'Deudor'), $b('39', 'Depreciación, amortización y agotamiento acumulados', 'Activo', 'Acreedor'),
            $b('40', 'Tributos y aportes por pagar', 'Pasivo', 'Acreedor'), $b('41', 'Remuneraciones y participaciones por pagar', 'Pasivo', 'Acreedor'),
            $b('42', 'Cuentas por pagar comerciales — terceros', 'Pasivo', 'Acreedor'), $b('43', 'Cuentas por pagar comerciales — relacionadas', 'Pasivo', 'Acreedor'),
            $b('44', 'Cuentas por pagar a accionistas, directores y gerentes', 'Pasivo', 'Acreedor'), $b('45', 'Obligaciones financieras', 'Pasivo', 'Acreedor'),
            $b('46', 'Cuentas por pagar diversas — terceros', 'Pasivo', 'Acreedor'), $b('47', 'Cuentas por pagar diversas — relacionadas', 'Pasivo', 'Acreedor'), $b('49', 'Ganancias diferidas', 'Pasivo', 'Acreedor'),
            $b('50', 'Capital', 'Patrimonio', 'Acreedor'), $b('52', 'Capital adicional', 'Patrimonio', 'Acreedor'), $b('58', 'Reservas', 'Patrimonio', 'Acreedor'), $b('59', 'Resultados acumulados', 'Patrimonio', 'Acreedor'),
            $r('60', 'Compras', 'Costo directo', 'Deudor'), $r('61', 'Variación de existencias', 'Costo directo', 'Deudor'), $r('62', 'Gastos de personal, directores y gerentes', 'Gasto operativo', 'Deudor'),
            $r('63', 'Gastos de servicios prestados por terceros', 'Gasto operativo', 'Deudor'), $r('64', 'Gastos por tributos', 'Gasto operativo', 'Deudor'), $r('65', 'Otros gastos de gestión', 'Gasto operativo', 'Deudor'),
            $r('66', 'Pérdida por medición de activos no financieros', 'Otros gastos', 'Deudor'), $r('67', 'Gastos financieros', 'Gasto financiero', 'Deudor'), $r('68', 'Valuación y deterioro de activos y provisiones', 'Gasto operativo', 'Deudor'),
            $r('69', 'Costo de ventas', 'Costo directo', 'Deudor'), $r('70', 'Ventas', 'Ingreso', 'Acreedor'), $r('73', 'Descuentos, rebajas y bonificaciones obtenidos', 'Otros ingresos', 'Acreedor'),
            $r('75', 'Otros ingresos de gestión', 'Otros ingresos', 'Acreedor'), $r('76', 'Ganancia por medición de activos no financieros', 'Otros ingresos', 'Acreedor'), $r('77', 'Ingresos financieros', 'Otros ingresos', 'Acreedor'),
            $r('88', 'Impuesto a la renta', 'Impuesto a la renta', 'Deudor'),
        ];
        DB::table('plan_cuentas')->insert(array_map(fn ($f) => ['codigo' => $f[0], 'nombre' => $f[1], 'ambito' => $f[2], 'grupo_contable' => $f[3], 'clasificacion' => $f[4], 'naturaleza' => $f[5], 'estado' => 'Validado', 'created_at' => $ahora, 'updated_at' => $ahora], $filas));

        if ($rol = DB::table('roles')->where('clave', 'contabilidad')->value('id')) {
            foreach (['ver', 'crear', 'editar', 'eliminar', 'exportar'] as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => 'plan-cuentas', 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'plan-cuentas')->delete();
        Schema::dropIfExists('plan_cuentas');
    }
};
