<?php

use App\Modules\BoxOffice\Http\Controllers\CourtesyCheckoutController;
use App\Modules\BoxOffice\Http\Controllers\ReportsController;
use App\Modules\BoxOffice\Http\Controllers\StageHoldController;
use App\Modules\BoxOffice\Http\Controllers\StageInfoController;
use App\Modules\BoxOffice\Http\Controllers\StageVenueController;
use App\Modules\BoxOffice\Http\Middleware\EnsureMenuPrivilege;
use App\Modules\BoxOffice\Http\Middleware\ShareBoxOfficeData;
use App\Modules\Dashboard\Enums\StaffType;
use App\Modules\Dashboard\Http\Controllers\AuthController;
use App\Modules\Dashboard\Http\Controllers\CashCutsController;
use App\Modules\Dashboard\Http\Controllers\EventsController;
use App\Modules\Dashboard\Http\Controllers\FormatMapperController;
use App\Modules\Dashboard\Http\Controllers\HomeController;
use App\Modules\Dashboard\Http\Controllers\PurchasesController;
use App\Modules\Dashboard\Http\Controllers\RefundsController;
use App\Modules\Dashboard\Http\Controllers\StaffController;
use App\Modules\Dashboard\Http\Controllers\TicketRelocationController;
use App\Modules\Dashboard\Http\Controllers\TicketsController;
use App\Modules\Dashboard\Http\Controllers\UserAccessController;
use App\Modules\Dashboard\Http\Controllers\UserDocumentsController;
use App\Modules\Dashboard\Http\Controllers\VenuesController;
use App\Modules\Dashboard\Http\Middleware\EnsureCashCutReviewer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Administración del back-office en /dashboard, como en el sistema anterior.
// La cuenta de clientes de Jetstream vive en /admin.
Route::middleware(['web', ShareBoxOfficeData::class.':admin'])
    ->prefix('dashboard')
    ->name('admin.')
    ->group(function () {
        Route::get('/', fn () => redirect()->route(Auth::guard('admin')->check() ? 'admin.home' : 'admin.login'))->name('root');

        Route::middleware('guest:admin')->group(function () {
            Route::get('login', [AuthController::class, 'create'])->name('login');
            Route::post('login', [AuthController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
        });

        Route::middleware('auth:admin')->group(function () {
            Route::post('logout', [AuthController::class, 'destroy'])->name('logout');
            Route::get('inicio', HomeController::class)->name('home');

            Route::middleware(EnsureMenuPrivilege::class.':eventos')->group(function () {
                Route::controller(EventsController::class)->prefix('eventos')->name('events.')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('nuevo', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::get('formatos/{escenario}', 'formats')->whereNumber('escenario')->name('formats');
                    Route::get('{evento}', 'show')->whereNumber('evento')->name('show');
                    Route::patch('{evento}/banderas', 'updateFlag')->whereNumber('evento')->name('flags');
                    Route::put('{evento}/localidades/{localidad}', 'updateLocality')->whereNumber(['evento', 'localidad'])->name('localities.update');
                    Route::put('{evento}/fila-virtual', 'updateQueue')->whereNumber('evento')->name('queue');
                    Route::put('{evento}/ubicacion', 'updateLocation')->whereNumber('evento')->name('location');
                    Route::get('ubicacion/buscar', 'searchLocation')->name('location.search');
                    Route::get('ubicacion/reverso', 'reverseLocation')->name('location.reverse');
                    Route::get('{evento}/compradores', 'buyers')->whereNumber('evento')->name('buyers');
                });

                Route::controller(TicketsController::class)->prefix('eventos/{evento}/boletos')->whereNumber('evento')->name('tickets.')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('excel', 'export')->name('export');
                    Route::delete('{boleto}', 'destroy')->whereNumber('boleto')->name('destroy');
                    Route::post('{boleto}/desbloquear', 'unlock')->whereNumber('boleto')->name('unlock');
                });
                Route::prefix('eventos/{evento}/boletos/reubicar')->whereNumber('evento')->name('tickets.relocate.')->group(function () {
                    Route::controller(TicketRelocationController::class)->group(function () {
                        Route::get('folio/{compra}', 'tickets')->whereNumber('compra')->name('tickets');
                        Route::post('folio/{compra}', 'storeTickets')->whereNumber('compra')->block(10, 10)->name('tickets.store');
                        Route::get('asientos', 'seats')->block(10, 10)->name('seats');
                        Route::post('asientos', 'storeSeats')->block(10, 10)->name('seats.store');
                        Route::get('confirmar', 'confirm')->block(10, 10)->name('confirm');
                        Route::post('confirmar', 'store')->block(10, 10)->name('store');
                    });
                    Route::get('asientos/seccion', StageInfoController::class)->block(10, 10)->name('stage');
                    Route::get('asientos/mapa', StageVenueController::class)->block(10, 10)->name('venue');
                    Route::post('asientos/apartar', StageHoldController::class)->middleware('throttle:120,1')->block(10, 10)->name('hold');
                });
                Route::post('eventos/{evento}/bloqueos-olmecas', [TicketsController::class, 'olmecas'])->whereNumber('evento')->name('events.olmecas');
                Route::get('eventos/boletos-por-fecha', [TicketsController::class, 'exportByDate'])->name('tickets.by-date');
                Route::get('eventos-excel/ticket', [TicketsController::class, 'exportByDate'])->name('tickets.by-date.legacy');
                Route::get('eventos/folios/{compra}', [TicketsController::class, 'purchase'])->whereNumber('compra')->name('folios.show');
                Route::delete('eventos/folios/{compra}', [TicketsController::class, 'destroyPurchase'])->whereNumber('compra')->name('folios.destroy');

                Route::get('eventos/{evento}/reembolsos', [RefundsController::class, 'index'])->whereNumber('evento')->name('refunds.index');
                Route::get('eventos/{evento}/reembolsos/excel', [RefundsController::class, 'export'])->whereNumber('evento')->name('refunds.export');
                Route::post('eventos/{evento}/reembolsos/{solicitud}/reembolsar', [RefundsController::class, 'resolve'])->whereNumber(['evento', 'solicitud'])->name('refunds.resolve');
                Route::get('eventos/{evento}/reembolsos/{solicitud}/{archivo}', [RefundsController::class, 'file'])
                    ->whereNumber(['evento', 'solicitud'])
                    ->whereIn('archivo', ['ine', 'boletos', 'evidencia'])
                    ->name('refunds.file');
                Route::get('eventos/defender', [RefundsController::class, 'defenderEvents'])->name('defender.index');
                Route::get('eventos/defender/reportes/{tipo}/{evento}', [ReportsController::class, 'show'])
                    ->whereIn('tipo', ['general-td', 'detallado-td', 'general', 'detallado'])
                    ->whereNumber('evento')
                    ->name('defender.report');
                Route::get('eventos-excel/participantes', [ReportsController::class, 'participantsExport'])->name('events.participants');

                Route::prefix('eventos/cortesias')->name('events.courtesies.')->controller(CourtesyCheckoutController::class)->group(function () {
                    Route::get('/', 'events')->name('index');

                    Route::prefix('{evento}')->whereNumber('evento')->group(function () {
                        Route::get('/', 'selection')->block(10, 10)->name('selection');
                        Route::post('/', 'storeSelection')->block(10, 10)->name('selection.store');
                        Route::get('asientos', StageInfoController::class)->block(10, 10)->name('stage');
                        Route::get('asientos/mapa', StageVenueController::class)->block(10, 10)->name('venue');
                        Route::post('asientos/apartar', StageHoldController::class)->middleware('throttle:120,1')->block(10, 10)->name('hold');
                        Route::get('confirmar', 'confirm')->block(10, 10)->name('confirm');
                        Route::post('confirmar', 'store')->block(10, 10)->name('store');
                        Route::get('listo', 'done')->block(10, 10)->name('done');
                        Route::get('imprimir', 'print')->name('print');
                        Route::get('digital', 'digital')->name('digital');
                        Route::get('zip', 'zip')->name('zip');
                        Route::post('whatsapp', 'whatsapp')->middleware('throttle:10,1')->name('whatsapp');
                        Route::post('finalizar', 'finish')->block(10, 10)->name('finish');
                    });
                });
            });

            Route::middleware(EnsureCashCutReviewer::class)
                ->prefix('cortes-caja')
                ->name('cash-cuts.')
                ->controller(CashCutsController::class)
                ->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{apertura}', 'show')->whereNumber('apertura')->name('show');
                    Route::post('{apertura}/visto-bueno', 'approve')->whereNumber('apertura')->name('approve');
                    Route::post('{apertura}/observacion', 'observe')->whereNumber('apertura')->name('observe');
                });

            Route::middleware(EnsureMenuPrivilege::class.':tickets-unlock,eventos')
                ->get('tickets-unlock', fn () => redirect()->route('admin.events.index')->with('success', 'Abre un evento y entra a "Boletos" para desbloquear su impresión.'))
                ->name('tickets.unlock-menu');

            Route::middleware(EnsureMenuPrivilege::class.':actualizar,eventos')->prefix('actualizar')->name('purchases.')->group(function () {
                Route::get('/', [PurchasesController::class, 'index'])->name('index');
                Route::post('{compra}/efectivo', [PurchasesController::class, 'convertToCash'])->whereNumber('compra')->name('cash');
                Route::post('{compra}/impresion', [TicketsController::class, 'enablePrinting'])->whereNumber('compra')->name('reprint');
                Route::get('{compra}/digital', [TicketsController::class, 'digital'])->whereNumber('compra')->name('digital');
            });

            Route::middleware(EnsureMenuPrivilege::class.':escenarios')
                ->prefix('escenarios')
                ->name('venues.')
                ->controller(VenuesController::class)
                ->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('nuevo', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::post('vista-previa', 'preview')->name('preview');
                    Route::get('{escenario}/editar', 'edit')->whereNumber('escenario')->name('edit');
                    Route::post('{escenario}', 'update')->whereNumber('escenario')->name('update');
                    Route::get('{escenario}/formatos', 'formats')->whereNumber('escenario')->name('formats');
                    Route::post('{escenario}/formatos', 'storeFormat')->whereNumber('escenario')->name('formats.store');
                    Route::put('{escenario}/formatos/{formato}', 'updateFormat')->whereNumber(['escenario', 'formato'])->name('formats.update');
                    // Mapeador desactivado: los mapas se configuran solo en el mapeador de deboletoadmin.
                    // Route::get('{escenario}/formatos/nuevo/mapeador', [FormatMapperController::class, 'create'])->whereNumber('escenario')->name('formats.mapper.create');
                    // Route::post('{escenario}/formatos/mapeador', [FormatMapperController::class, 'store'])->whereNumber('escenario')->name('formats.mapper.store');
                    // Route::get('{escenario}/formatos/{formato}/mapeador', [FormatMapperController::class, 'edit'])->whereNumber(['escenario', 'formato'])->name('formats.mapper');
                    // Route::put('{escenario}/formatos/{formato}/mapeador', [FormatMapperController::class, 'update'])->whereNumber(['escenario', 'formato'])->name('formats.mapper.update');
                });

            Route::middleware(EnsureMenuPrivilege::class.':administradores')
                ->prefix('administradores/{usuario}/documentos')
                ->whereNumber('usuario')
                ->name('documents.')
                ->controller(UserDocumentsController::class)
                ->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->name('store');
                    Route::get('{documento}', 'download')->whereNumber('documento')->name('download');
                    Route::delete('{documento}', 'destroy')->whereNumber('documento')->name('destroy');
                });

            Route::middleware(EnsureMenuPrivilege::class)
                ->prefix('{tipo}')
                ->whereIn('tipo', StaffType::sections())
                ->name('staff.')
                ->group(function () {
                    Route::controller(StaffController::class)->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('nuevo', 'create')->name('create');
                        Route::post('/', 'store')->name('store');
                        Route::get('{usuario}/editar', 'edit')->whereNumber('usuario')->name('edit');
                        Route::put('{usuario}', 'update')->whereNumber('usuario')->name('update');
                        Route::delete('{usuario}', 'destroy')->whereNumber('usuario')->name('destroy');
                        Route::post('{usuario}/reactivar', 'restore')->whereNumber('usuario')->name('restore');
                    });

                    Route::prefix('{usuario}')->whereNumber('usuario')->controller(UserAccessController::class)->group(function () {
                        Route::get('eventos', 'events')->name('events');
                        Route::post('eventos', 'assignEvent')->name('events.store');
                        Route::delete('eventos/{evento}', 'removeEvent')->whereNumber('evento')->name('events.destroy');
                        Route::get('privilegios', 'privileges')->name('privileges');
                        Route::put('privilegios', 'syncPrivileges')->name('privileges.update');
                    });
                });
        });
    });
