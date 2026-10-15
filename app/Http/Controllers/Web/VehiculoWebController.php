<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Models\Vehiculo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VehiculoWebController extends Controller
{
    public function index(): View
    {
        $this->authorizeManagement();

        $vehiculos = Vehiculo::withCount([
            'serviciosDomicilio as servicios_activos_count' => fn ($query) => $query->whereNotIn('estado', ['COMPLETADO', 'CANCELADO']),
        ])->orderBy('placa')->get();

        return view('vehiculos.index', compact('vehiculos'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManagement();

        $validated = $request->validate([
            'placa' => ['required', 'string', 'max:20', 'unique:vehiculos,placa'],
            'modelo' => ['required', 'string', 'max:100'],
            'estado' => ['required', 'in:ACTIVO,MANTENIMIENTO,INACTIVO'],
        ]);

        Vehiculo::create($validated);

        return redirect()->route('domicilios.vehiculos.index')->with('success', 'Vehículo registrado.');
    }

    public function update(Request $request, Vehiculo $vehiculo): RedirectResponse
    {
        $this->authorizeManagement();

        $validated = $request->validate([
            'placa' => ['required', 'string', 'max:20', Rule::unique('vehiculos', 'placa')->ignore($vehiculo->id_vehiculo, 'id_vehiculo')],
            'modelo' => ['required', 'string', 'max:100'],
            'estado' => ['required', 'in:ACTIVO,MANTENIMIENTO,INACTIVO'],
        ]);

        $vehiculo->update($validated);

        return redirect()->route('domicilios.vehiculos.index')->with('success', 'Vehículo actualizado.');
    }

    private function authorizeManagement(): void
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser || ! $currentUser->canAccessModule('profesionales')) {
            abort(403, 'No tienes permisos para administrar vehículos.');
        }
    }
}
