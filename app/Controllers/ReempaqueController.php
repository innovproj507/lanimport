<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Csrf;
use CodeIgniter\HTTP\RedirectResponse;
use Courier\Auth\Infrastructure\Security\SessionManager;
use Courier\Cliente\Application\ListarClientes\ListarClientesHandler;
use Courier\Cliente\Application\ListarClientes\ListarClientesQuery;
use Courier\Cliente\Domain\ClienteRepositoryInterface;
use Courier\Lpn\Domain\LpnRepositoryInterface;
use Courier\Reempaque\Application\CancelarReempaque\CancelarReempaqueCommand;
use Courier\Reempaque\Application\CancelarReempaque\CancelarReempaqueHandler;
use Courier\Reempaque\Application\IniciarReempaque\IniciarReempaqueCommand;
use Courier\Reempaque\Application\IniciarReempaque\IniciarReempaqueHandler;
use Courier\Reempaque\Application\ListarReempaqueOrdenes\ListarReempaqueOrdenesHandler;
use Courier\Reempaque\Application\ListarReempaqueOrdenes\ListarReempaqueOrdenesQuery;
use Courier\Reempaque\Application\VerReempaqueOrden\VerReempaqueOrdenHandler;
use Courier\Reempaque\Application\VerReempaqueOrden\VerReempaqueOrdenQuery;
use Courier\Reempaque\Domain\TipoReempaque;
use Courier\Salida\Domain\CargasParaSalidaInterface;
use Courier\Shared\Domain\Exception\NotFoundException;
use Courier\Shared\Domain\Exception\ValidationException;

/**
 * Reempaque: trafico ordena que cargas de un cliente se reempacan (y como); bodega lo
 * ejecuta en la app de la PDA caja por caja. Aqui trafico crea la orden, ve su avance e
 * imprime las etiquetas de las cajas nuevas.
 */
final class ReempaqueController extends BaseController
{
    /** "Ordenar reempaque": clientes (uno o varios), sus cargas con bultos listos, tipo e instruccion para bodega. */
    public function index(): string
    {
        return $this->renderOrdenar($this->clientesElegidos($this->request->getGet('cliente_id')), null, [], '', '');
    }

    /**
     * cliente_id puede venir uno (?cliente_id=x) o varios (?cliente_id[]=x&cliente_id[]=y).
     *
     * @return array<int, string>
     */
    private function clientesElegidos(mixed $valor): array
    {
        $ids = is_array($valor) ? $valor : [$valor];

        return array_values(array_unique(array_filter(array_map(static fn ($v) => trim((string) $v), $ids))));
    }

    /**
     * @param array<int, string> $clienteIds
     * @param array<int, string> $seleccionadas
     */
    private function renderOrdenar(array $clienteIds, ?string $error, array $seleccionadas, string $tipo, string $instrucciones): string
    {
        if ($error !== null) {
            $this->response->setStatusCode(422);
        }

        $repoClientes = $this->container()->get(ClienteRepositoryInterface::class);
        $elegidos = array_values(array_filter(array_map(static fn (string $id) => $repoClientes->findById($id), $clienteIds)));
        $idsElegidos = array_map(static fn ($c) => $c->id(), $elegidos);
        // Cargas en bodega (mismo listado que "Armar salida"), de los clientes elegidos.
        $todas = $this->container()->get(CargasParaSalidaInterface::class)->listar();
        $cargas = array_values(array_filter($todas, static fn (array $c) => in_array($c['clienteId'], $idsElegidos, true)));
        if (count($idsElegidos) > 1) {
            usort($cargas, static fn (array $a, array $b) => strcasecmp((string) $a['cliente'], (string) $b['cliente']));
        }

        // Para elegir el cliente: solo los que tienen bultos listos para reempacar (escaneados y libres).
        $clientesConBultos = [];
        foreach ($todas as $c) {
            if ($c['listos'] <= 0) {
                continue;
            }
            $clientesConBultos[$c['clienteId']] ??= ['id' => $c['clienteId'], 'nombre' => $c['cliente'], 'marcas' => [], 'cargas' => 0, 'bultos' => 0];
            $clientesConBultos[$c['clienteId']]['cargas']++;
            $clientesConBultos[$c['clienteId']]['bultos'] += $c['listos'];
            if (($c['marca'] ?? '') !== '') {
                $clientesConBultos[$c['clienteId']]['marcas'][$c['marca']] = true;
            }
        }
        usort($clientesConBultos, static fn ($a, $b) => strcasecmp($a['nombre'], $b['nombre']));

        return view('reempaque/ordenar', [
            'clientesConBultos' => $clientesConBultos,
            'clientes' => $this->container()->get(ListarClientesHandler::class)->handle(new ListarClientesQuery()),
            'elegidos' => $elegidos,
            'cliente' => count($elegidos) === 1 ? $elegidos[0] : null,
            'cargas' => $cargas,
            'tipos' => TipoReempaque::seleccionables(),
            'seleccionadas' => $seleccionadas,
            'tipo' => $tipo,
            'instrucciones' => $instrucciones,
            'error' => $error,
        ]);
    }

    public function store(): RedirectResponse|string
    {
        $clienteIds = $this->clientesElegidos($this->request->getPost('cliente_id'));
        $tipo = (string) ($this->request->getPost('tipo') ?? '');
        $instrucciones = trim((string) ($this->request->getPost('instrucciones') ?? ''));
        $cargaIds = $this->request->getPost('carga_ids') ?? [];
        $cargaIds = is_array($cargaIds) ? array_values(array_unique(array_map('strval', $cargaIds))) : [];

        if (!Csrf::verify($this->request->getPost('_csrf'))) {
            return $this->renderOrdenar($clienteIds, 'Sesion expirada, intente de nuevo.', $cargaIds, $tipo, $instrucciones);
        }

        /** @var SessionManager $sessionManager */
        $sessionManager = $this->container()->get(SessionManager::class);

        try {
            // Entran los bultos ya escaneados y libres de cada carga marcada.
            $lpnIds = $this->container()->get(CargasParaSalidaInterface::class)->lpnsListos($cargaIds);

            $ordenId = $this->container()->get(IniciarReempaqueHandler::class)->handle(new IniciarReempaqueCommand(
                $tipo,
                $clienteIds,
                $lpnIds,
                (string) $sessionManager->currentUsuarioId(),
                $instrucciones !== '' ? $instrucciones : null,
                (string) ($this->request->getPost('cliente_destino_id') ?? '') ?: null,
            ));

            $_SESSION['reempaque_mensaje'] = 'Orden enviada a bodega con ' . count($lpnIds) . ' bultos. Bodega la ve en la app (Reempaque).';

            return redirect()->to('/reempaques/' . $ordenId);
        } catch (ValidationException $e) {
            return $this->renderOrdenar($clienteIds, $e->getMessage(), $cargaIds, $tipo, $instrucciones);
        }
    }

    /** Avance de la orden: bultos por empacar, cajas armadas (con su contenido) e impresion de etiquetas. */
    public function show(string $id): string
    {
        $orden = $this->container()->get(VerReempaqueOrdenHandler::class)->handle(new VerReempaqueOrdenQuery($id));

        if ($orden === null) {
            $this->response->setStatusCode(404);

            return 'Orden de reempaque no encontrada.';
        }

        $lpns = $this->container()->get(LpnRepositoryInterface::class);
        $lpnsPorId = [];

        foreach (array_merge($orden->origenLpnIds(), $orden->destinoLpnIds()) as $lpnId) {
            $lpnsPorId[$lpnId] = $lpns->findById($lpnId);
        }

        $mensaje = $_SESSION['reempaque_mensaje'] ?? null;
        $error = $_SESSION['reempaque_error'] ?? null;
        unset($_SESSION['reempaque_mensaje'], $_SESSION['reempaque_error']);

        return view('reempaque/detalle', [
            'orden' => $orden,
            'cliente' => $orden->clienteId() !== null ? $this->container()->get(ClienteRepositoryInterface::class)->findById($orden->clienteId()) : null,
            // Reempaque de varios clientes: todos (cada caja va a nombre del de su contenido).
            'clientesOrden' => $orden->clienteId() === null ? $this->clientesDeOrden($orden->id()) : [],
            'clientes' => $this->container()->get(ListarClientesHandler::class)->handle(new ListarClientesQuery()),
            'ingreso' => $this->datosNuevoIngreso($orden, $lpnsPorId),
            'clienteCajas' => $orden->clienteDestinoId() !== null ? $this->container()->get(ClienteRepositoryInterface::class)->findById($orden->clienteDestinoId()) : null,
            'lpnsPorId' => $lpnsPorId,
            'mensaje' => $mensaje,
            'error' => $error,
        ]);
    }

    /**
     * Datos para "Nuevo ingreso con las medidas de las cajas": la carga ya generada, o los valores
     * por defecto del formulario (descripcion y valor de las cargas originales).
     *
     * @param array<string, \Courier\Lpn\Domain\Lpn|null> $lpnsPorId
     * @return array{generadas: array<int, \Courier\Carga\Domain\Carga>, descripcion: string, valor: float, tipoEnvio: string}
     */
    private function datosNuevoIngreso(\Courier\Reempaque\Domain\ReempaqueOrden $orden, array $lpnsPorId): array
    {
        $cargas = $this->container()->get(\Courier\Carga\Domain\CargaRepositoryInterface::class);
        $generadasIds = $this->container()->get(\Courier\Reempaque\Domain\ReempaqueOrdenRepositoryInterface::class)->cargasGeneradas($orden->id());

        $originales = [];
        foreach ($orden->origenLpnIds() as $id) {
            $cargaId = $lpnsPorId[$id]?->cargaId();
            if ($cargaId !== null && !isset($originales[$cargaId])) {
                $originales[$cargaId] = $cargas->findById($cargaId);
            }
        }

        $descripciones = [];
        $valor = 0.0;
        $tipoEnvio = 'aereo';
        foreach (array_filter($originales) as $c) {
            foreach ($c->lineas() as $l) {
                $descripciones[mb_strtoupper(trim($l->descripcion()))] = true;
                $valor += $l->valor();
            }
        }

        return [
            'generadas' => array_values(array_filter(array_map(static fn (string $id) => $cargas->findById($id), $generadasIds))),
            'descripcion' => implode(', ', array_filter(array_keys($descripciones))),
            'valor' => round($valor, 2),
            'tipoEnvio' => $tipoEnvio,
        ];
    }

    /** @return array<int, \Courier\Cliente\Domain\Cliente> */
    private function clientesDeOrden(string $ordenId): array
    {
        $repo = $this->container()->get(ClienteRepositoryInterface::class);
        $clientes = array_values(array_filter(array_map(
            static fn (string $id) => $repo->findById($id),
            $this->container()->get(\Courier\Reempaque\Domain\ReempaqueOrdenRepositoryInterface::class)->clientesDeOrden($ordenId),
        )));
        usort($clientes, static fn ($a, $b) => strcasecmp($a->nombreCompleto(), $b->nombreCompleto()));

        return $clientes;
    }

    /** Genera el nuevo ingreso (tracking nuevo) con las medidas de cada caja. */
    public function nuevoIngreso(string $id): RedirectResponse
    {
        if (!Csrf::verify($this->request->getPost('_csrf'))) {
            $_SESSION['reempaque_error'] = 'Sesion expirada, intente de nuevo.';

            return redirect()->to('/reempaques/' . $id . '#nuevo-ingreso');
        }

        $num = static fn ($v): float => (float) str_replace(',', '.', trim((string) $v));
        $medidas = [];
        foreach ((array) ($this->request->getPost('caja') ?? []) as $cajaId => $m) {
            $m = (array) $m;
            $medidas[(string) $cajaId] = [
                'ancho' => $num($m['ancho'] ?? 0),
                'alto' => $num($m['alto'] ?? 0),
                'largo' => $num($m['largo'] ?? 0),
                'peso' => $num($m['peso'] ?? 0),
                'p3' => trim((string) ($m['p3'] ?? '')) !== '' ? $num($m['p3']) : null,
            ];
        }
        $_SESSION['reempaque_ingreso_form'] = $_POST;

        try {
            $r = $this->container()->get(\Courier\Reempaque\Application\GenerarIngresoReempaque\GenerarIngresoReempaqueHandler::class)
                ->handle(new \Courier\Reempaque\Application\GenerarIngresoReempaque\GenerarIngresoReempaqueCommand(
                    $id,
                    $medidas,
                    (string) $this->request->getPost('tipo_envio'),
                    (string) $this->request->getPost('descripcion'),
                    $num($this->request->getPost('valor')),
                    (string) $this->request->getPost('notas'),
                    (string) ($_SESSION['usuario_id'] ?? ''),
                ));
        } catch (ValidationException|NotFoundException $e) {
            $_SESSION['reempaque_error'] = $e->getMessage();

            return redirect()->to('/reempaques/' . $id . '#nuevo-ingreso');
        }

        unset($_SESSION['reempaque_ingreso_form']);
        // A la recepcion de la carga nueva: imprimir sus etiquetas (una por caja) y escanearlas.
        $trackings = implode(', ', array_map(static fn ($g) => $g['tracking'] . ' (' . $g['cajas'] . ' caja' . ($g['cajas'] === 1 ? '' : 's') . ')', $r['generadas']));
        $resto = ($r['reempacadas'] !== [] ? '; ' . implode(', ', $r['reempacadas']) . ' quedan como Reempacada' : '')
            . '. Imprima las etiquetas, peguelas en las cajas y escanéelas en Recepcion.';

        // Una sola carga nueva: a su recepcion. Varias (una por carga de origen): a la orden, que las lista.
        if (count($r['generadas']) > 1) {
            $_SESSION['reempaque_mensaje'] = 'Nuevos ingresos creados, uno por cada carga: ' . $trackings . $resto;

            return redirect()->to('/reempaques/' . $id . '#nuevo-ingreso');
        }

        $_SESSION['carga_aviso'] = ['tipo' => 'ok', 'texto' => "Nuevo ingreso {$r['tracking']} creado con las cajas del reempaque" . $resto];

        return redirect()->to('/cargas/' . $r['cargaId']);
    }

    /** Cambia a nombre de que cliente quedan las cajas (las cargas no cambian). */
    public function clienteCajas(string $id): RedirectResponse
    {
        if (!Csrf::verify($this->request->getPost('_csrf'))) {
            $_SESSION['reempaque_error'] = 'Sesion expirada, intente de nuevo.';

            return redirect()->to('/reempaques/' . $id);
        }

        try {
            $nombre = $this->container()->get(\Courier\Reempaque\Application\CambiarClienteCajas\CambiarClienteCajasHandler::class)
                ->handle($id, (string) $this->request->getPost('cliente_cajas_id'));
            $_SESSION['reempaque_mensaje'] = "Las cajas quedan a nombre de {$nombre}. Las cargas siguen a nombre de su cliente.";
        } catch (ValidationException|\Courier\Shared\Domain\Exception\NotFoundException $e) {
            $_SESSION['reempaque_error'] = $e->getMessage();
        }

        return redirect()->to('/reempaques/' . $id);
    }

    public function cancelar(string $id): RedirectResponse
    {
        if (Csrf::verify($this->request->getPost('_csrf'))) {
            try {
                $this->container()->get(CancelarReempaqueHandler::class)->handle(new CancelarReempaqueCommand($id));
                $_SESSION['reempaque_mensaje'] = 'Orden cancelada: los bultos vuelven a estar libres y las cajas nuevas se descartaron.';
            } catch (NotFoundException|ValidationException $e) {
                $_SESSION['reempaque_mensaje'] = $e->getMessage();
            }
        }

        return redirect()->to('/reempaques/' . $id);
    }

    public function historial(): string
    {
        $estado = (string) ($this->request->getGet('estado') ?? '');
        $clienteId = (string) ($this->request->getGet('cliente_id') ?? '');

        $ordenes = $this->container()->get(ListarReempaqueOrdenesHandler::class)->handle(new ListarReempaqueOrdenesQuery(
            $estado !== '' ? $estado : null,
            $clienteId !== '' ? $clienteId : null,
        ));

        $clientes = $this->container()->get(ListarClientesHandler::class)->handle(new ListarClientesQuery());
        $mapaClientes = [];

        foreach ($clientes as $cliente) {
            $mapaClientes[$cliente->id()] = $cliente->nombreCompleto();
        }

        // Reempaques de varios clientes: sus nombres.
        $repoOrdenes = $this->container()->get(\Courier\Reempaque\Domain\ReempaqueOrdenRepositoryInterface::class);
        $variosClientes = [];
        foreach ($ordenes as $o) {
            if ($o->clienteId() === null) {
                $nombres = array_map(static fn (string $id) => $mapaClientes[$id] ?? '—', $repoOrdenes->clientesDeOrden($o->id()));
                sort($nombres);
                $variosClientes[$o->id()] = $nombres;
            }
        }

        return view('reempaque/historial', [
            'ordenes' => $ordenes,
            'mapaClientes' => $mapaClientes,
            'variosClientes' => $variosClientes,
            'clientes' => $clientes,
            'filtros' => ['estado' => $estado, 'cliente_id' => $clienteId],
        ]);
    }
}
