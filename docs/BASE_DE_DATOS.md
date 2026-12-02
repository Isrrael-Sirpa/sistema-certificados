# Base de datos: esquema y diccionario

**Sistema:** Plataforma de Gestión, emisión, diseño y verificación de certificados UMSA
**Versión documentada:** 2.6.0
**Corte:** diciembre de 2026
**Fuente:** migraciones de `database/migrations/` disponibles en este repositorio. Los tipos concretos y reglas de nulabilidad corresponden a las definiciones Laravel; el tipo físico puede variar según el motor configurado.

Este documento describe el esquema final luego de aplicar todas las migraciones, no el esquema de una base de datos local concreta. Laravel incluye además tablas de infraestructura (`cache`, `jobs`, sesiones, etc.) en el módulo 3.2.

## Contenido

1. [Visión general](#1-visión-general)
2. [Diagrama entidad-relación](#2-diagrama-entidad-relación)
3. [Diccionario de datos](#3-diccionario-de-datos)
   - [3.1 Organizacional y multitenancy](#31-organizacional-y-multitenancy)
   - [3.2 Seguridad, roles, usuarios e infraestructura](#32-seguridad-roles-usuarios-e-infraestructura)
   - [3.3 Beneficiarios y portafolio académico](#33-beneficiarios-y-portafolio-académico)
   - [3.4 Actividades académicas y resoluciones](#34-actividades-académicas-y-resoluciones)
   - [3.5 Plantillas, versiones y diseñador visual](#35-plantillas-versiones-y-diseñador-visual)
   - [3.6 Certificados, tipos, secuencias y verificación pública](#36-certificados-tipos-secuencias-y-verificación-pública)
   - [3.7 Auditoría, ajustes y recursos institucionales](#37-auditoría-ajustes-y-recursos-institucionales)
4. [Esquemas JSON](#4-esquemas-json)
5. [Matriz de claves foráneas](#5-matriz-de-claves-foráneas)

## 1. Visión general

El esquema reúne unidades organizacionales, cuentas y roles, un padrón de beneficiarios con números de registro por unidad, actividades con autorización por resolución, plantillas versionadas y certificados con datos de emisión congelados. Las migraciones no implementan una restricción de base de datos multitenant global: el alcance por unidad se expresa mediante las FK nullable descritas abajo y la lógica de aplicación.

Las tablas de negocio enumeradas en los módulos 3.1–3.7 son las creadas por las migraciones de dominio. Se agregan en 3.2 las tablas estándar de Laravel para autenticación, caché y colas. `migrations` es administrada por Laravel y no está definida por una migración del proyecto.

## 2. Diagrama entidad-relación

```mermaid
erDiagram
    ORGANIZATIONAL_UNITS ||--o{ USERS : unidad
    ORGANIZATIONAL_UNITS ||--o{ ACTIVITIES : organiza
    ORGANIZATIONAL_UNITS ||--o{ ACTIVITY_ALLOWED_UNITS : autoriza
    ACTIVITIES ||--o{ ACTIVITY_ALLOWED_UNITS : delimita
    ORGANIZATIONAL_UNITS ||--o{ CERTIFICATE_TEMPLATES : propietaria
    ORGANIZATIONAL_UNITS ||--o{ CERTIFICATES : emite
    ORGANIZATIONAL_UNITS ||--o{ BENEFICIARIES : principal
    BENEFICIARIES ||--o{ BENEFICIARY_REGISTRATION_NUMBERS : registros
    ORGANIZATIONAL_UNITS ||--o{ BENEFICIARY_REGISTRATION_NUMBERS : asigna
    ACTIVITIES ||--o{ ACTIVITY_PARTICIPANTS : nómina
    BENEFICIARIES ||--o{ ACTIVITY_PARTICIPANTS : participa
    BENEFICIARY_REGISTRATION_NUMBERS o|--o{ ACTIVITY_PARTICIPANTS : registro
    ACTIVITIES ||--o| ACTIVITY_CERTIFICATE_CONFIGS : configuración
    CERTIFICATE_TYPES o|--o{ ACTIVITIES : tipo_predeterminado
    CERTIFICATE_TEMPLATES o|--o{ ACTIVITY_CERTIFICATE_CONFIGS : plantilla
    CERTIFICATE_TEMPLATES ||--o{ CERTIFICATE_TEMPLATE_VERSIONS : versiones
    CERTIFICATE_TEMPLATE_VERSIONS o|--o{ CERTIFICATES : versión_fijada
    CERTIFICATE_TYPES ||--o{ CERTIFICATES : clasifica
    ACTIVITIES ||--o{ CERTIFICATES : acredita
    BENEFICIARIES ||--o{ CERTIFICATES : titular
    CERTIFICATE_TEMPLATES ||--o{ CERTIFICATES : plantilla_base
    USERS ||--o{ CERTIFICATES : genera
    CERTIFICATES ||--o{ CERTIFICATE_VERIFICATIONS : verificaciones
    USERS o|--o{ AUDIT_LOGS : actor
    USERS o|--o{ INSTITUTIONAL_ASSETS : carga
    ORGANIZATIONAL_UNITS o|--o{ INSTITUTIONAL_ASSETS : alcance
    USERS o|--o{ CERTIFICATE_TEMPLATES : crea
    USERS o|--o{ CERTIFICATE_TEMPLATE_VERSIONS : crea
```

`o|` indica una referencia nullable cuando la FK permite `NULL`. La relación `activity_participants.registration_number_id` también es nullable. Las tablas polimórficas y de infraestructura no se muestran como relaciones Eloquent/FK adicionales.

## 3. Diccionario de datos

Convenciones: `id` equivale a `BIGINT UNSIGNED AUTO_INCREMENT`; `foreignId` equivale a `BIGINT UNSIGNED`; `timestamps` agrega `created_at` y `updated_at` nullable; `softDeletes` agrega `deleted_at` nullable. `UK` = índice único, `IDX` = índice, `PK` = primaria, `FK` = foránea. Cuando no se indica nulabilidad, la columna es NOT NULL. Los valores por defecto se especifican explícitamente.

### 3.1 Organizacional y multitenancy

#### `organizational_units`

| Columna | Tipo | Nulo / default | Clave |
|---|---|---|---|
| id | BIGINT UNSIGNED | no, autoincremento | PK |
| name | VARCHAR(150) | no | |
| code | VARCHAR(50) | no | UK |
| type | VARCHAR(30) | no, `carrera` | |
| faculty_name | VARCHAR(150) | no, `Facultad de Tecnología` | |
| responsible_title | VARCHAR(100) | sí | |
| responsible_name | VARCHAR(150) | sí | |
| is_active | BOOLEAN | no, `true` | |
| description | TEXT | sí | |
| created_at, updated_at | TIMESTAMP | sí | |

Tipos de unidad usados por la aplicación: carrera, departamento, instituto y administrativo; la columna es VARCHAR, no ENUM.

### 3.2 Seguridad, roles, usuarios e infraestructura

#### `roles`

| Columna | Tipo | Nulo / default | Clave |
|---|---|---|---|
| id | BIGINT UNSIGNED | no, autoincremento | PK |
| name | VARCHAR(255) | no | UK |
| display_name | VARCHAR(255) | no | |
| description | VARCHAR(255) | sí | |
| created_at, updated_at | TIMESTAMP | sí | |

#### `users`

| Columna | Tipo | Nulo / default | Clave |
|---|---|---|---|
| id | BIGINT UNSIGNED | no, autoincremento | PK |
| role_id | BIGINT UNSIGNED | no | FK → roles.id |
| organizational_unit_id | BIGINT UNSIGNED | sí | FK → organizational_units.id |
| name | VARCHAR(255) | no | |
| email | VARCHAR(255) | no | UK |
| email_verified_at | TIMESTAMP | sí | |
| password | VARCHAR(255) | no | |
| is_active | BOOLEAN | no, `true` | |
| last_login_at | TIMESTAMP | sí | |
| remember_token | VARCHAR(100) | sí | |
| created_at, updated_at | TIMESTAMP | sí | |

#### Tablas de infraestructura Laravel

| Tabla | Columnas (tipo; nullable indicado con `?`) | Índices y notas |
|---|---|---|
| `password_reset_tokens` | `email` VARCHAR(255) PK; `token` VARCHAR(255); `created_at` TIMESTAMP? | Tabla de recuperación de contraseña. |
| `sessions` | `id` VARCHAR(255) PK; `user_id` BIGINT UNSIGNED?; `ip_address` VARCHAR(45)?; `user_agent` TEXT?; `payload` LONGTEXT; `last_activity` INT | IDX `user_id`, IDX `last_activity`; user_id no tiene FK declarada. |
| `cache` | `key` VARCHAR(255) PK; `value` MEDIUMTEXT; `expiration` BIGINT | IDX `expiration`. |
| `cache_locks` | `key` VARCHAR(255) PK; `owner` VARCHAR(255); `expiration` BIGINT | IDX `expiration`. |
| `jobs` | `id` BIGINT UNSIGNED PK; `queue` VARCHAR(255); `payload` LONGTEXT; `attempts` SMALLINT UNSIGNED; `reserved_at` INT UNSIGNED?; `available_at` INT UNSIGNED; `created_at` INT UNSIGNED | IDX `queue`. |
| `job_batches` | `id` VARCHAR(255) PK; `name` VARCHAR(255); `total_jobs`, `pending_jobs`, `failed_jobs` INT; `failed_job_ids` LONGTEXT; `options` MEDIUMTEXT?; `cancelled_at` INT?; `created_at` INT; `finished_at` INT? | Sin FK declaradas. |
| `failed_jobs` | `id` BIGINT UNSIGNED PK; `uuid` VARCHAR(255) UK; `connection`, `queue` VARCHAR(255); `payload`, `exception` LONGTEXT; `failed_at` TIMESTAMP NOT NULL, default CURRENT | IDX compuesto (`connection`, `queue`, `failed_at`). |

### 3.3 Beneficiarios y portafolio académico

#### `beneficiaries`

| Columna | Tipo | Nulo / default | Clave |
|---|---|---|---|
| id | BIGINT UNSIGNED | no, autoincremento | PK |
| document_type | VARCHAR(30) | no, `CI` | |
| document_number | VARCHAR(50) | no | |
| first_name | VARCHAR(100) | no | |
| last_name | VARCHAR(100) | no | |
| academic_title | VARCHAR(50) | sí | |
| email | VARCHAR(150) | sí | |
| phone | VARCHAR(50) | sí | |
| institution_or_department | VARCHAR(150) | sí | |
| primary_organizational_unit_id | BIGINT UNSIGNED | sí | FK → organizational_units.id |
| notes | TEXT | sí | |
| created_at, updated_at, deleted_at | TIMESTAMP | sí | `deleted_at` soft delete |

Índices: UK (`document_type`, `document_number`); IDX (`last_name`, `first_name`). No hay unicidad de `document_number` por sí solo.

#### `beneficiary_registration_numbers`

| Columna | Tipo | Nulo / default | Clave |
|---|---|---|---|
| id | BIGINT UNSIGNED | no, autoincremento | PK |
| beneficiary_id | BIGINT UNSIGNED | no | FK → beneficiaries.id, ON DELETE CASCADE |
| organizational_unit_id | BIGINT UNSIGNED | no | FK → organizational_units.id, ON DELETE RESTRICT |
| registration_number | VARCHAR(50) | no | UK |
| created_at, updated_at | TIMESTAMP | sí | |

Índice único compuesto (`beneficiary_id`, `organizational_unit_id`), nombre `bnr_beneficiary_unit_unique`.

### 3.4 Actividades académicas y resoluciones

#### `activities`

| Columna | Tipo | Nulo / default | Clave |
|---|---|---|---|
| id | BIGINT UNSIGNED | no, autoincremento | PK |
| name | VARCHAR(255) | no | |
| description | TEXT | sí | |
| activity_type | VARCHAR(80) | no | |
| start_date, end_date | DATE | no | |
| academic_hours | INT UNSIGNED | no, `0` | |
| resolution_number | VARCHAR(100) | sí | |
| resolution_document_path | VARCHAR(255) | sí | |
| resolution_document_name | VARCHAR(255) | sí | |
| target_audience_mode | VARCHAR(30) | no, `own_unit` | |
| location | VARCHAR(255) | sí | |
| organizer | VARCHAR(255) | sí, `NULL` (migración final) | |
| responsible_authority | VARCHAR(255) | sí | |
| organizational_unit_id | BIGINT UNSIGNED | sí | FK → organizational_units.id |
| certificate_type_id | BIGINT UNSIGNED | sí | FK → certificate_types.id |
| min_passing_score | DECIMAL(5,2) | sí | |
| requires_payment | BOOLEAN | no, `false` | |
| cost_amount | DECIMAL(10,2) | no, `0` | |
| status | VARCHAR(30) | no, `activa` | |
| created_at, updated_at, deleted_at | TIMESTAMP | sí | `deleted_at` soft delete |

Índices: compuesto (`activity_type`, `status`); `start_date`. No hay índice explícito adicional para las columnas de costo/resolución.

#### `activity_allowed_units`

`id` BIGINT UNSIGNED PK; `activity_id` BIGINT UNSIGNED NOT NULL FK → activities.id ON DELETE CASCADE; `organizational_unit_id` BIGINT UNSIGNED NOT NULL FK → organizational_units.id ON DELETE CASCADE; `created_at`, `updated_at` TIMESTAMP nullable. UK compuesta (`activity_id`, `organizational_unit_id`).

#### `activity_participants`

`id` BIGINT UNSIGNED PK; `activity_id` BIGINT UNSIGNED NOT NULL FK → activities.id CASCADE; `beneficiary_id` BIGINT UNSIGNED NOT NULL FK → beneficiaries.id CASCADE; `registration_number_id` BIGINT UNSIGNED nullable FK → beneficiary_registration_numbers.id SET NULL; `role` VARCHAR(50) NOT NULL default `Participante`; `status` VARCHAR(30) NOT NULL default `inscrito`; `score` DECIMAL(5,2) nullable; `score_label` VARCHAR(150) nullable; `career_eligible` BOOLEAN NOT NULL default `true`; `ineligibility_reason` VARCHAR(255) nullable; `payment_confirmed` BOOLEAN NOT NULL default `false`; `created_at`, `updated_at` TIMESTAMP nullable.

Índices: UK (`activity_id`, `beneficiary_id`); IDX (`activity_id`, `status`). La migración de `registration_number_id` no crea índice compuesto nuevo aparte del índice que aporta la FK.

#### `activity_certificate_configs`

`id` BIGINT UNSIGNED PK; `activity_id` BIGINT UNSIGNED NOT NULL UK/FK → activities.id ON DELETE CASCADE; `certificate_template_id` BIGINT UNSIGNED nullable FK → certificate_templates.id ON DELETE SET NULL; `validity_mode` VARCHAR(30) nullable; `validity_years` SMALLINT UNSIGNED nullable; `show_score_on_pdf` BOOLEAN NOT NULL default `true`; `show_score_on_portal` BOOLEAN NOT NULL default `true`; `custom_title` VARCHAR(255) nullable; `custom_body_text` TEXT nullable; `primary_color`, `secondary_color` VARCHAR(20) nullable; `selected_asset_ids`, `custom_signatures`, `custom_fields_schema` JSON nullable; `created_at`, `updated_at` TIMESTAMP nullable.

### 3.5 Plantillas, versiones y diseñador visual

#### `certificate_templates`

`id` BIGINT UNSIGNED PK; `name` VARCHAR(120) NOT NULL; `slug` VARCHAR(100) NOT NULL UK; `category` VARCHAR(60) NOT NULL default `general`; `organizational_unit_id` BIGINT UNSIGNED nullable FK → organizational_units.id ON DELETE SET NULL; `description` VARCHAR(255) nullable; `view_path` VARCHAR(150) NOT NULL default `certificates.templates.default`; `orientation` VARCHAR(20) NOT NULL default `landscape`; `current_version` INT UNSIGNED NOT NULL default `1`; `background_image` VARCHAR(255) nullable; `configuration` JSON nullable; `is_active` BOOLEAN NOT NULL default `true`; `is_default` BOOLEAN NOT NULL default `false`; `created_by_user_id` BIGINT UNSIGNED nullable FK → users.id ON DELETE SET NULL; `created_at`, `updated_at` TIMESTAMP nullable.

#### `certificate_template_versions`

`id` BIGINT UNSIGNED PK; `certificate_template_id` BIGINT UNSIGNED NOT NULL FK → certificate_templates.id ON DELETE CASCADE; `version_number` INT UNSIGNED NOT NULL default `1`; `name` VARCHAR(150) NOT NULL; `orientation` VARCHAR(20) NOT NULL default `landscape`; `design_schema` JSON NOT NULL; `change_summary` VARCHAR(255) nullable; `created_by_user_id` BIGINT UNSIGNED nullable FK → users.id ON DELETE SET NULL; `created_at`, `updated_at` TIMESTAMP nullable. UK compuesta (`certificate_template_id`, `version_number`) llamada `tpl_version_unique`.

### 3.6 Certificados, tipos, secuencias y verificación pública

#### `certificate_types`

`id` BIGINT UNSIGNED PK; `code` VARCHAR(50) NOT NULL UK; `name` VARCHAR(100) NOT NULL; `description` VARCHAR(255) nullable; `validity_mode` VARCHAR(30) NOT NULL default `years`; `default_validity_years` SMALLINT UNSIGNED nullable default `3`; `has_score` BOOLEAN NOT NULL default `false`; `score_scale` VARCHAR(50) nullable default `Sobre 100 puntos`; `min_passing_score` DECIMAL(5,2) nullable default `51.00`; `icon` VARCHAR(50) NOT NULL default `📜`; `badge_color` VARCHAR(30) NOT NULL default `blue`; `is_active` BOOLEAN NOT NULL default `true`; `created_at`, `updated_at` TIMESTAMP nullable.

#### `certificates`

`id` BIGINT UNSIGNED PK; `certificate_code` VARCHAR(50) NOT NULL UK; `verification_token` UUID NOT NULL UK; `beneficiary_id` BIGINT UNSIGNED NOT NULL FK → beneficiaries.id RESTRICT; `activity_id` BIGINT UNSIGNED NOT NULL FK → activities.id RESTRICT; `organizational_unit_id` BIGINT UNSIGNED nullable FK → organizational_units.id SET NULL; `certificate_type_id` BIGINT UNSIGNED NOT NULL FK → certificate_types.id RESTRICT; `certificate_template_id` BIGINT UNSIGNED NOT NULL FK → certificate_templates.id RESTRICT; `template_version_id` BIGINT UNSIGNED nullable FK → certificate_template_versions.id SET NULL; `generated_by_user_id` BIGINT UNSIGNED NOT NULL FK → users.id RESTRICT; `issue_date` DATE NOT NULL; `expiration_date` DATE nullable (cambió a nullable en migración 2026-10-28); `validity_type` VARCHAR(30) NOT NULL default `years`; `status` VARCHAR(20) NOT NULL default `VIGENTE`; `is_public` BOOLEAN NOT NULL default `true`; `revoked_at` TIMESTAMP nullable; `revocation_reason` TEXT nullable; `revoked_by_user_id` BIGINT UNSIGNED nullable FK → users.id SET NULL; `pdf_path`, `qr_path` VARCHAR(255) nullable; `integrity_hash` VARCHAR(64) nullable; `score` DECIMAL(5,2) nullable; `score_label` VARCHAR(150) nullable; `snapshot_data`, `custom_fields_data` JSON nullable; `created_at`, `updated_at` TIMESTAMP nullable.

Índices: UK en `certificate_code` y `verification_token`; IDX (`status`, `expiration_date`); IDX `issue_date`; IDX compuesto (`activity_id`, `beneficiary_id`, `certificate_type_id`, `revoked_at`) llamado `certificates_activity_beneficiary_type_revoked_index`.

#### `certificate_sequences`

`year` SMALLINT UNSIGNED PK; `last_number` BIGINT UNSIGNED NOT NULL default `0`. Sin timestamps ni FK.

#### `certificate_verifications`

`id` BIGINT UNSIGNED PK; `certificate_id` BIGINT UNSIGNED NOT NULL FK → certificates.id ON DELETE CASCADE; `ip_address` VARCHAR(45) nullable; `user_agent` TEXT nullable; `verification_method` VARCHAR(30) NOT NULL default `qr_scan`; `verified_at` TIMESTAMP NOT NULL default CURRENT. IDX (`certificate_id`, `verified_at`). No tiene `created_at` / `updated_at`.

### 3.7 Auditoría, ajustes y recursos institucionales

#### `audit_logs`

`id` BIGINT UNSIGNED PK; `user_id` BIGINT UNSIGNED nullable FK → users.id ON DELETE SET NULL; `action` VARCHAR(80) NOT NULL; `entity_type` VARCHAR(100) nullable; `entity_id` BIGINT UNSIGNED nullable; `description` VARCHAR(255) nullable; `old_values`, `new_values` JSON nullable; `ip_address` VARCHAR(45) nullable; `user_agent` TEXT nullable; `created_at`, `updated_at` TIMESTAMP nullable. Índices: (`action`, `created_at`) y (`entity_type`, `entity_id`). La pareja de entidad no es una FK polimórfica.

#### `settings`

`id` BIGINT UNSIGNED PK; `key` VARCHAR(100) NOT NULL UK; `value` TEXT nullable; `group` VARCHAR(50) NOT NULL default `general`; `type` VARCHAR(20) NOT NULL default `string`; `display_name` VARCHAR(150) nullable; `description` VARCHAR(255) nullable; `created_at`, `updated_at` TIMESTAMP nullable. IDX `group`.

#### `institutional_assets`

`id` BIGINT UNSIGNED PK; `name` VARCHAR(150) NOT NULL; `type` VARCHAR(30) NOT NULL; `file_path` VARCHAR(255) NOT NULL; `mime_type` VARCHAR(80) nullable; `metadata` JSON nullable; `is_mandatory` BOOLEAN NOT NULL default `false`; `is_active` BOOLEAN NOT NULL default `true`; `organizational_unit_id` BIGINT UNSIGNED nullable FK → organizational_units.id ON DELETE SET NULL; `is_global` BOOLEAN NOT NULL default `true`; `display_order` INT UNSIGNED NOT NULL default `0`; `created_by_user_id` BIGINT UNSIGNED nullable FK → users.id ON DELETE SET NULL; `created_at`, `updated_at` TIMESTAMP nullable. Índices: (`type`, `is_active`) y (`organizational_unit_id`, `is_active`). Tipos de recurso documentados en el modelo: logo, signature, stamp, watermark, background, decorative.

## 4. Esquemas JSON

### 4.1 `design_schema`

La base de datos declara `certificate_template_versions.design_schema` como JSON NOT NULL. `certificate_templates.configuration` es JSON nullable y contiene/configura el diseño actual heredado. Las migraciones no fijan un contrato JSON ni un conjunto rígido de propiedades; los valores aceptados se normalizan en la aplicación. `PaperSizeService` reconoce `a4` (210 × 297 mm), `letter` (215,9 × 279,4 mm), `oficio` (216 × 330 mm) y `legal` (215,9 × 355,6 mm), con orientación `landscape` o `portrait`; si no reconoce el formato usa A4. La propiedad de página normalizada usa `paper_format`, `orientation`, `width_mm` y `height_mm`. `orientation` en las tablas es VARCHAR(20), no ENUM.

Forma orientativa del documento persistido, no una restricción impuesta por MySQL:

```json
{
  "layout_profile": "blank",
  "primary_color": "#024966",
  "secondary_color": "#d4af37",
  "accent_color": "#b45309",
  "text_color": "#1e293b",
  "font_family": "Helvetica",
  "border_style": "ornamental-double",
  "page": {
    "paper_format": "a4",
    "orientation": "landscape",
    "width_mm": 297,
    "height_mm": 210,
    "background_color": "#ffffff",
    "background_asset_id": null,
    "border_width_px": 3,
    "border_inset_mm": 8,
    "content_margin_mm": 12
  },
  "elements": [
    {
      "id": "element-id",
      "type": "text",
      "name": "Nombre del beneficiario",
      "content": "{{beneficiario.nombre}}",
      "x": 0,
      "y": 0,
      "width": 100,
      "height": 20,
      "z_index": 20,
      "opacity": 1,
      "is_visible": true,
      "is_locked": false,
      "styles": { "font_size": 22, "font_family": "DejaVu Serif" }
    }
  ]
}
```

Tipos y campos opcionales de elemento dependen del normalizador y renderizador; no deben interpretarse como columnas o validación de base de datos. Los ajustes de configuración por actividad se guardan separadamente en `activity_certificate_configs`.

### 4.2 `snapshot_data` y JSON relacionados

`certificates.snapshot_data` congela información usada en el documento al emitirlo; `custom_fields_data` guarda datos de campos personalizados. Ambos son JSON nullable. Las migraciones no especifican las claves internas ni garantizan por sí mismas inmutabilidad criptográfica. Otros JSON de dominio: `certificate_templates.configuration`, `certificate_template_versions.design_schema`, `activity_certificate_configs.selected_asset_ids`, `custom_signatures`, `custom_fields_schema`, `audit_logs.old_values` y `new_values`, `institutional_assets.metadata`.

## 5. Matriz de claves foráneas

| Tabla.columna | Referencia | Nulable | Acción al borrar |
|---|---|---:|---|
| users.role_id | roles.id | no | RESTRICT |
| users.organizational_unit_id | organizational_units.id | sí | SET NULL |
| beneficiaries.primary_organizational_unit_id | organizational_units.id | sí | SET NULL |
| beneficiary_registration_numbers.beneficiary_id | beneficiaries.id | no | CASCADE |
| beneficiary_registration_numbers.organizational_unit_id | organizational_units.id | no | RESTRICT |
| activities.organizational_unit_id | organizational_units.id | sí | SET NULL |
| activities.certificate_type_id | certificate_types.id | sí | SET NULL |
| activity_allowed_units.activity_id | activities.id | no | CASCADE |
| activity_allowed_units.organizational_unit_id | organizational_units.id | no | CASCADE |
| activity_participants.activity_id | activities.id | no | CASCADE |
| activity_participants.beneficiary_id | beneficiaries.id | no | CASCADE |
| activity_participants.registration_number_id | beneficiary_registration_numbers.id | sí | SET NULL |
| activity_certificate_configs.activity_id | activities.id | no | CASCADE; además UNIQUE |
| activity_certificate_configs.certificate_template_id | certificate_templates.id | sí | SET NULL |
| certificate_templates.organizational_unit_id | organizational_units.id | sí | SET NULL |
| certificate_templates.created_by_user_id | users.id | sí | SET NULL |
| certificate_template_versions.certificate_template_id | certificate_templates.id | no | CASCADE |
| certificate_template_versions.created_by_user_id | users.id | sí | SET NULL |
| certificates.beneficiary_id | beneficiaries.id | no | RESTRICT |
| certificates.activity_id | activities.id | no | RESTRICT |
| certificates.organizational_unit_id | organizational_units.id | sí | SET NULL |
| certificates.certificate_type_id | certificate_types.id | no | RESTRICT |
| certificates.certificate_template_id | certificate_templates.id | no | RESTRICT |
| certificates.template_version_id | certificate_template_versions.id | sí | SET NULL |
| certificates.generated_by_user_id | users.id | no | RESTRICT |
| certificates.revoked_by_user_id | users.id | sí | SET NULL |
| certificate_verifications.certificate_id | certificates.id | no | CASCADE |
| audit_logs.user_id | users.id | sí | SET NULL |
| institutional_assets.organizational_unit_id | organizational_units.id | sí | SET NULL |
| institutional_assets.created_by_user_id | users.id | sí | SET NULL |

Relaciones deliberadamente sin FK: `sessions.user_id`; `audit_logs.entity_type/entity_id` (par polimórfico); tablas de infraestructura y `certificate_sequences`. `activity_certificate_configs.selected_asset_ids` es JSON, sin integridad referencial individual a recursos.
