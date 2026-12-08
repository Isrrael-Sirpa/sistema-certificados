@extends('layouts.app')

@section('page-title', 'Editar usuario')
@section('page-subtitle', 'Actualización de datos, permisos y acceso institucional')

@section('content')
<div class="ft-form-page" x-data="{
    roles: @js($roles->keyBy('id')->map->only(['name'])),
    roleId: @js((string) old('role_id', $user->role_id)),
    unitId: @js((string) old('organizational_unit_id', $user->organizational_unit_id)),
    password: '',
    confirmation: '',
    showPassword: false,
    showConfirmPassword: false,
    submitting: false,
    get selectedRole() { return this.roles[this.roleId] || null; },
    get requiresUnit() { return this.selectedRole !== null && this.selectedRole.name !== 'admin'; }
}">
    <header class="ft-form-hero">
        <div class="min-w-0">
            <span class="ft-form-kicker">Administración de accesos</span>
            <h2 class="wrap-break-word">{{ $user->name }}</h2>
            <p>Actualiza la identidad, la unidad de trabajo y el acceso de esta cuenta.</p>
        </div>
        <a href="{{ route('users.index') }}" class="ft-form-back">← Volver a usuarios</a>
    </header>

    <form method="POST" action="{{ route('users.update', $user) }}"
          @submit="submitting = true"
          x-effect="$refs.confirmation?.setCustomValidity(confirmation && confirmation !== password ? 'Las contraseñas deben coincidir.' : '')">
        @csrf
        @method('PUT')

        <div class="ft-form-grid">
            <div>
                <section class="ft-form-section">
                    <div class="ft-section-heading">
                        <span class="ft-section-number">01</span>
                        <div><h3>Datos de la persona</h3><p>Nombre y correo que identifican la cuenta.</p></div>
                    </div>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="name" class="ft-field-label">Nombre completo <span class="text-action">*</span></label>
                            <input type="text" name="name" id="name" value="{{ old('name', $user->name) }}" required autocomplete="name"
                                   class="ft-input" @error('name') aria-invalid="true" aria-describedby="edit-user-name-error" @enderror>
                            @error('name')<p id="edit-user-name-error" class="ft-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="email" class="ft-field-label">Correo institucional <span class="text-action">*</span></label>
                            <input type="email" name="email" id="email" value="{{ old('email', $user->email) }}" required autocomplete="email"
                                   class="ft-input" @error('email') aria-invalid="true" aria-describedby="edit-user-email-error" @enderror>
                            @error('email')<p id="edit-user-email-error" class="ft-field-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>

                <section class="ft-form-section">
                    <div class="ft-section-heading">
                        <span class="ft-section-number">02</span>
                        <div><h3>Rol y unidad de trabajo</h3><p>Define qué funciones y actividades puede gestionar la cuenta.</p></div>
                    </div>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="role_id" class="ft-field-label">Rol del usuario <span class="text-action">*</span></label>
                            <select name="role_id" id="role_id" x-model="roleId" required class="ft-input"
                                    @error('role_id') aria-invalid="true" aria-describedby="edit-user-role-error" @enderror>
                                @foreach($roles as $role)
                                    <option value="{{ $role->id }}" @selected(old('role_id', $user->role_id) == $role->id)>{{ $role->display_name }}</option>
                                @endforeach
                            </select>
                            @error('role_id')<p id="edit-user-role-error" class="ft-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="organizational_unit_id" class="ft-field-label">Carrera o departamento <span x-show="requiresUnit" class="text-action" aria-hidden="true">*</span></label>
                            <select name="organizational_unit_id" id="organizational_unit_id" x-model="unitId" :required="requiresUnit" class="ft-input"
                                    aria-describedby="edit-user-unit-help{{ $errors->has('organizational_unit_id') ? ' edit-user-unit-error' : '' }}"
                                    @error('organizational_unit_id') aria-invalid="true" @enderror>
                                <option value="" x-text="requiresUnit ? 'Selecciona la unidad que gestionará' : 'Sin unidad específica'">Sin unidad específica</option>
                                @foreach($units as $unit)
                                    <option value="{{ $unit->id }}" @selected(old('organizational_unit_id', $user->organizational_unit_id) == $unit->id)>{{ $unit->name }} ({{ $unit->type_label }}){{ $unit->is_active ? '' : ' - Inactiva' }}</option>
                                @endforeach
                            </select>
                            <p id="edit-user-unit-help" class="ft-field-help">Si el rol no es Administrador Central, se debe asignar una unidad organizacional activa.</p>
                            <p x-show="requiresUnit && !unitId" x-cloak class="ft-field-help mt-2" aria-live="polite">Selecciona una unidad organizacional activa; es obligatoria para este rol.</p>
                            @error('organizational_unit_id')<p id="edit-user-unit-error" class="ft-field-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>

                <section class="ft-form-section">
                    <div class="ft-section-heading">
                        <span class="ft-section-number">03</span>
                        <div>
                            <h3>Contraseña</h3>
                            <p>Completa ambos campos si deseas cambiarla (mínimo 8 caracteres).</p>
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        {{-- Nueva contraseña --}}
                        <div>
                            <label for="password" class="ft-field-label">Nueva contraseña</label>
                            <div class="relative">
                                <input id="password"
                                       name="password"
                                       type="password"
                                       :type="showPassword ? 'text' : 'password'"
                                       x-model="password"
                                       :required="confirmation.length > 0"
                                       minlength="8"
                                       autocomplete="new-password"
                                       placeholder="Mínimo 8 caracteres"
                                       class="ft-input pr-10"
                                       @error('password') aria-invalid="true" aria-describedby="edit-user-password-error" @enderror>

                                <button type="button"
                                        @click="showPassword = !showPassword"
                                        :aria-pressed="showPassword"
                                        :aria-label="showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                        class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-700 focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-1 cursor-pointer">
                                    <span x-show="!showPassword">
                                        <x-icon name="eye" class="size-4" />
                                    </span>
                                    <span x-show="showPassword" x-cloak>
                                        <x-icon name="eye-off" class="size-4" />
                                    </span>
                                </button>
                            </div>
                            @error('password')<p id="edit-user-password-error" class="ft-field-error">{{ $message }}</p>@enderror
                        </div>

                        {{-- Confirmar contraseña --}}
                        <div>
                            <label for="password_confirmation" class="ft-field-label">Confirmar contraseña</label>
                            <div class="relative">
                                <input id="password_confirmation"
                                       x-ref="confirmation"
                                       name="password_confirmation"
                                       type="password"
                                       :type="showConfirmPassword ? 'text' : 'password'"
                                       x-model="confirmation"
                                       :required="password.length > 0"
                                       minlength="8"
                                       autocomplete="new-password"
                                       placeholder="Repite la contraseña"
                                       class="ft-input pr-10">

                                <button type="button"
                                        @click="showConfirmPassword = !showConfirmPassword"
                                        :aria-pressed="showConfirmPassword"
                                        :aria-label="showConfirmPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                        class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-700 focus:outline-hidden cursor-pointer">
                                    <span x-show="!showConfirmPassword">
                                        <x-icon name="eye" class="size-4" />
                                    </span>
                                    <span x-show="showConfirmPassword" x-cloak>
                                        <x-icon name="eye-off" class="size-4" />
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Indicador de coincidencia en tiempo real --}}
                    <div x-show="password.length > 0 || confirmation.length > 0" x-cloak class="mt-3">
                        <p class="text-xs inline-flex items-center gap-1" :class="password === confirmation ? 'text-emerald-700' : 'text-action'" aria-live="polite">
                            <x-icon name="check" x-show="password === confirmation" class="size-4" />
                            <span x-text="password === confirmation ? 'Las contraseñas coinciden' : 'Las contraseñas no coinciden'"></span>
                        </p>
                    </div>
                </section>
            </div>

            <aside class="ft-form-aside">
                <h3>Estado del acceso</h3>
                <p class="ft-field-help">La cuenta puede iniciar sesión mientras esté activa.</p>
                <label class="mt-4 flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border border-border bg-brand-soft/50 px-3 py-2 text-sm font-semibold text-brand">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active)) class="size-4 accent-brand">
                    Cuenta activa
                </label>
            </aside>
        </div>

        <div class="ft-form-actions">
            <a href="{{ route('users.index') }}" class="ft-form-secondary">Cancelar</a>
            <button type="submit" :disabled="submitting" class="ft-form-primary">
                <span x-text="submitting ? 'Guardando cambios…' : 'Guardar cambios'">Guardar cambios</span>
            </button>
        </div>
    </form>
</div>
@endsection