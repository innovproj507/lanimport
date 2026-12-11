<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use CodeIgniter\HTTP\ResponseInterface;
use Courier\Cliente\Application\SolicitarRegistroCliente\SolicitarRegistroClienteCommand;
use Courier\Cliente\Application\SolicitarRegistroCliente\SolicitarRegistroClienteHandler;
use Courier\Cliente\Infrastructure\Storage\ClienteDocumentoStorage;
use Courier\Shared\Domain\Exception\ValidationException;
use Courier\Shared\Domain\ValueObject\Uuid;

final class ClienteSolicitudApiController extends BaseApiController
{
    public function store(): ResponseInterface
    {
        $nombre = trim((string) $this->request->getPost('nombre'));
        $apellido = trim((string) $this->request->getPost('apellido')) ?: null;
        $email = trim((string) $this->request->getPost('email'));
        $telefono = trim((string) $this->request->getPost('telefono')) ?: null;
        $direccion = trim((string) $this->request->getPost('direccion')) ?: null;
        $empresa = trim((string) $this->request->getPost('empresa')) ?: null;
        $pais = trim((string) $this->request->getPost('pais')) ?: null;

        if ($nombre === '' || $email === '') {
            return $this->error('Nombre y correo electronico son obligatorios.', 422);
        }

        $clienteId = (string) Uuid::generate();
        $storage = $this->container()->get(ClienteDocumentoStorage::class);
        $archivos = [];

        try {
            // Se valida todo antes de mover nada; si el registro falla despues, se borran los archivos.
            $subidos = $this->archivosSubidos();
            foreach ($subidos as $subido) {
                $storage->validar($subido);
            }
            foreach ($subidos as $subido) {
                $archivos[] = $storage->store($clienteId, $subido);
            }

            $command = new SolicitarRegistroClienteCommand(
                $clienteId,
                $nombre,
                $apellido,
                $email,
                $telefono,
                $direccion,
                $empresa,
                $pais,
                $archivos,
            );

            $result = $this->container()->get(SolicitarRegistroClienteHandler::class)->handle($command);

            return $this->success(['cliente_id' => $result->clienteId, 'codigo' => $result->codigo], 201);
        } catch (\Throwable $e) {
            foreach ($archivos as $guardado) {
                $storage->eliminar($guardado['ruta_archivo']);
            }
            if ($e instanceof ValidationException) {
                return $this->error($e->getMessage(), 422);
            }
            throw $e;
        }
    }

    /** @return array<int, array{name: string, tmp_name: string, error: int, size: int}> */
    private function archivosSubidos(): array
    {
        $resultado = [];

        foreach ($_FILES['documentos']['name'] ?? [] as $i => $nombreArchivo) {
            if ((int) $_FILES['documentos']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $resultado[] = [
                'name' => (string) $nombreArchivo,
                'tmp_name' => (string) $_FILES['documentos']['tmp_name'][$i],
                'error' => (int) $_FILES['documentos']['error'][$i],
                'size' => (int) $_FILES['documentos']['size'][$i],
            ];
        }

        return $resultado;
    }
}
