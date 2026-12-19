<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Bitácora de solo escritura y encadenada: cada entrada guarda el hash SHA-256 de la anterior.
 * Cambiar o borrar una entrada, incluso directo en la base de datos, rompe la cadena y se detecta con verificar().
 */
class Auditoria extends Model
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    protected $table = 'auditoria';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['detalle' => 'array', 'created_at' => 'datetime'];

    protected $hidden = ['hash_previo'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('La bitácora no se modifica.'));
        static::deleting(fn () => throw new \LogicException('La bitácora no se borra.'));
    }

    /** Forma estable de un valor: claves ordenadas, para que el hash no dependa del orden con que la base guarda el JSON. */
    private static function canonico(mixed $v): mixed
    {
        if (is_array($v)) {
            $v = array_map(fn ($x) => self::canonico($x), $v);
            array_is_list($v) || ksort($v);
        }

        return $v;
    }

    /**
     * Hash de una entrada a partir de sus campos propios y del hash de la anterior.
     *
     * @param  array<string, mixed>  $f  user_id, accion, recurso, registro_id, detalle (arreglo o texto JSON), ip, created_at (texto)
     */
    public static function huella(array $f, string $previo): string
    {
        $detalle = $f['detalle'] ?? null;
        is_string($detalle) && $detalle = json_decode($detalle, true);

        return hash('sha256', json_encode([
            $f['user_id'] === null ? null : (int) $f['user_id'], $f['accion'], $f['recurso'] ?? null, $f['registro_id'] === null ? null : (int) $f['registro_id'],
            self::canonico($detalle), $f['ip'] ?? null, (string) $f['created_at'], $previo,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function registrar(string $accion, ?string $recurso = null, ?int $registroId = null, array $detalle = [], ?int $userId = null): void
    {
        $campos = [
            'user_id' => $userId ?? auth('api')->id(), 'accion' => $accion, 'recurso' => $recurso, 'registro_id' => $registroId,
            'detalle' => $detalle ?: null, 'ip' => request()?->ip(), 'created_at' => now()->format('Y-m-d H:i:s'),
        ];
        // Las entradas se encadenan de una en una: el candado evita que dos peticiones simultáneas usen el mismo hash previo.
        Cache::lock('bitacora.cadena', 10)->block(8, function () use ($campos) {
            DB::transaction(function () use ($campos) {
                $previo = DB::table('auditoria')->whereNotNull('hash')->orderByDesc('id')->value('hash') ?? self::GENESIS;
                static::create($campos + ['hash_previo' => $previo, 'hash' => self::huella($campos, $previo)]);
            });
        });
    }

    /**
     * Recorre toda la cadena. Devuelve si está íntegra y, si no, la primera entrada alterada.
     *
     * @return array{integra: bool, revisadas: int, rota_en: int|null, motivo: string|null}
     */
    public static function verificar(): array
    {
        $previo = self::GENESIS;
        $n = 0;
        $rota = null;
        $motivo = null;
        DB::table('auditoria')->orderBy('id')->chunkById(1000, function ($filas) use (&$previo, &$n, &$rota, &$motivo) {
            foreach ($filas as $f) {
                if ($f->hash === null) {
                    $rota = $f->id;
                    $motivo = 'Entrada sin hash';

                    return false;
                }
                if ($f->hash_previo !== $previo) {
                    $rota = $f->id;
                    $motivo = 'Falta una entrada anterior o su cadena fue alterada';

                    return false;
                }
                if (self::huella((array) $f, $previo) !== $f->hash) {
                    $rota = $f->id;
                    $motivo = 'El contenido de la entrada fue modificado';

                    return false;
                }
                $previo = $f->hash;
                $n++;
            }
        });

        return ['integra' => $rota === null, 'revisadas' => $n, 'rota_en' => $rota, 'motivo' => $motivo];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
