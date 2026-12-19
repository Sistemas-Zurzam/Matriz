<?php

namespace App\Registros;

use App\Models\Registro;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Archivo de sustento de un registro: se guarda en el disco privado y solo se entrega con sesión y permiso. */
final class Adjuntos
{
    /** @return string nombre con el que se muestra el archivo */
    public function guardar(Registro $reg, UploadedFile $f, string $recurso): string
    {
        $this->borrar($reg);
        $nombre = mb_substr(preg_replace('/[^\p{L}\p{N}._ ()-]/u', '_', $f->getClientOriginalName()), 0, 120);
        $reg->forceFill(['sustento_archivo' => $f->store("sustentos/{$recurso}"), 'sustento_nombre' => $nombre])->save();

        return $nombre;
    }

    /** Quita el archivo del disco (no toca las columnas del registro). */
    public function borrar(Registro $reg): void
    {
        if ($ruta = $reg->getRawOriginal('sustento_archivo')) {
            Storage::delete($ruta);
        }
    }

    public function quitar(Registro $reg): void
    {
        $this->borrar($reg);
        $reg->forceFill(['sustento_archivo' => null, 'sustento_nombre' => null])->save();
    }

    public function ruta(Registro $reg): ?string
    {
        $ruta = $reg->getRawOriginal('sustento_archivo');

        return $ruta && Storage::exists($ruta) ? $ruta : null;
    }
}
