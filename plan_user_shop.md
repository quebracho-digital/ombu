# Plan: User Shop — Wallet/Email Registration, Permissions, Seller Dashboard

## Objetivo
Que cualquier usuario (wallet o email) pueda registrarse, convertirse en vendedor y gestionar sus propios listings desde un dashboard, igual que Quebracho o un importador verificado.

---

## 1. Registro Unificado (Wallet + Email)

### Flujo actual
- **Wallet**: `wallet_auth` → SIWX → crea cuenta Drupal + vincula wallet (`wallet_auth` lo hace)
- **Email**: Drupal core registration → email verification

### Qué falta (con correcciones)
| Paso | Acción | Dónde |
|------|--------|-------|
| 1 | Ruta única `/register` que detecta wallet conectado o muestra form email | `ombu.routing.yml` + controller |
| 2 | Si wallet: `wallet_auth` crea cuenta + vincula wallet. **No role `seller` automático** (aprobación manual) | `wallet_auth` hook |
| 3 | Si email: registro estándar + verificación email. **No role `seller` automático** | `hook_user_insert` |
| 4 | Onboarding vendedor (multistep form) → **solo address** (EVM/Solana), pricing, perfil. **No `field_seller_key`** (las claves nunca se guardan) | Nuevo form `SellerOnboardingForm` |

### Onboarding Vendedor (3 pasos, corregido)
1. **Wallet/Address**: Elegir wallet vinculada existente (`wallet_auth`) o address frío (EVM/Solana) → guarda en `field_seller_address`. **No `field_seller_key`**.
2. **Pricing**: Red por defecto + currency (x402 price field settings)
3. **Perfil**: Descripción + links (campos `field_description`, `field_links` ya existen en user)

> **Regla**: Los vendedores se aprueban a mano (Leo). Nuevos listings quedan unpublished hasta aprobación staff. No "verified seller" badge para auto-registrados.

---

## 2. Permisos (con correcciones)

### Nuevos permisos (`ombu.permissions.yml`)
```yaml
create own listings:
  title: 'Create own listings'
  restrict access: true

edit own listings:
  title: 'Edit own listings'
  restrict access: true

view own sales:
  title: 'View own sales'
  restrict access: true

manage own wallet:
  title: 'Manage own wallet links'
  restrict access: true

access dashboard:
  title: 'Access unified dashboard'
  restrict access: true
```

### Roles
- `seller` (se otorga **manual** por staff tras onboarding) → tiene los 4 permisos arriba
- `admin` → hereda todo + `view ombu dashboard`

### Access Control en Listing
```php
// En hook_entity_access o ListingAccessControlHandler
// 'create' → seller role + wallet vinculada
// 'update' → owner (wallet del listing coincide con wallet vinculada del user)
```

---

## 3. Dashboard Abstracto (Unificado Admin + Seller)

### Concepto
Un **`DashboardService`** que construye tarjetas (cards) según permisos del usuario actual. Cada tarjeta declara:
- `id` único
- `title` traducible
- `permission` requerida (o `NULL` = público)
- `weight` para orden
- `builder` callable que devuelve `[facts, links, note, wide]`

### Arquitectura (corregida: sin atributos PHP 8, usa tagged services en YAML)

```yaml
# ombu.services.yml
services:
  ombu.dashboard_service:
    class: Drupal\ombu\Dashboard\DashboardService
    arguments: [!tagged_iterator ombu.dashboard_card]
```

```php
// src/Dashboard/DashboardService.php
final class DashboardService {
  public function __construct(
    private readonly iterable $cardBuilders,  // tagged services 'ombu.dashboard_card'
    private readonly AccountProxyInterface $currentUser,
  ) {}

  public function build(): array {
    $cards = [];
    foreach ($this->cardBuilders as $builder) {
      if ($builder->getPermission() && !$this->currentUser->hasPermission($builder->getPermission())) {
        continue;
      }
      $cards[] = $builder->build();
    }
    usort($cards, fn($a, $b) => $a['weight'] <=> $b['weight']);
    return $cards;
  }
}

// Interface
interface DashboardCardBuilderInterface {
  public function getId(): string;
  public function getTitle(): TranslatableMarkup;
  public function getPermission(): ?string;
  public function getWeight(): int;
  public function build(): array;  // [facts, links, note, wide]
}

// En ombu.services.yml cada builder:
# services:
#   ombu.dashboard_card.admin_stop:
#     class: Drupal\ombu\Dashboard\Builder\AdminStopCard
#     tags: [{ name: ombu.dashboard_card }]
```

### Rutas
| Ruta | Controlador | Permiso |
|------|-------------|---------|
| `/dashboard` | `DashboardController::overview()` | `access dashboard` (nuevo, genérico) |
| `/admin/ombu` | `DashboardController::admin()` | `view ombu dashboard` (existente) |
| `/my-listings` | `DashboardController::seller()` | `view own listings` (existente via view) |

**Un controlador, tres entry points** que filtran tarjetas por permiso.

### Tarjetas por Contexto

| Tarjeta | Admin (`/admin/ombu`) | Seller (`/my-listings`) |
|---------|----------------------|------------------------|
| Stop switch | ✅ | ❌ |
| Sales stats | ✅ (global) | ✅ (propias) |
| Search health | ✅ | ❌ |
| Cron/queues | ✅ | ❌ |
| Imports | ✅ | ❌ |
| Screening | ✅ | ❌ |
| Wallet changes | ✅ | ❌ |
| Errors | ✅ | ❌ |
| Moderation | ✅ | ❌ |
| Blog | ✅ | ❌ |
| **Mis Listings** | ❌ | ✅ |
| **Mis Ventas** | ❌ | ✅ |
| **Wallet** | ❌ | ✅ |
| **Perfil** | ❌ | ✅ |
| **Crear Listing** | ❌ | ✅ (botón/acción) |

---

## 4. Dashboard Vendedor (`/my-listings` extendido)

### Vista existente
`my_listings` en `/my-listings` (menú account, permiso `authenticated`) → ya lista listings que pagan a tus wallets.

### Qué agregar (extender view `my_listings`)

| Componente | Cómo |
|------------|------|
| **Header "Add listing"** | Header area en view → link a `/market/sell` (SellForm existente) |
| **Tab "Ventas"** | Display nuevo `page_2` path `/my-listings/sales` → filtra `ombu_sales` por seller actual (argumento contextual) |
| **Tab "Wallet"** | Display `page_3` path `/my-listings/wallet` → embed user wallet UI |
| **Tab "Perfil"** | Display `page_4` path `/my-listings/profile` → edit user fields |
| **Botón "Claim" en listings ajenos** | **Ya existe via ownership rule**: SellForm requiere wallet vinculada que paga el listing; My listings muestra los que pagan a tus wallets. Documentar gaps si los hay. |

### Acciones en "Mis Listings" (ya existen via operations)
- Editar → form Commerce product
- Traducir → content_translation
- Desactivar → unpublish

---

## 5. Formulario de Listing (Create/Edit)

### Reutilizar form Commerce existente
`core.entity_form_display.commerce_product.listing.default` ya tiene todos los campos:
- Requeridos: title, body, category, service, x402_price, network
- Opcionales: tags, endpoint, OpenAPI, A2UI, images/videos/files, seller_note
- Owner: `uid` = current user (auto en hook_entity_presave)
- Source: `field_source` = 'ours' (auto)

### Validaciones extra (hook_entity_presave)
- Precio > 0
- Categoría seleccionada
- Service válido
- Si endpoint → URL válida

### Moderación simple
- Estado inicial: `draft` (unpublished)
- Botón "Publicar" → `$listing->setPublished()->save()`
- **Aprobación manual staff** antes de published (no auto-publish)

---

## 6. Verificación de Propiedad / Claim (corregido)

**Ownership y claim ya existen; reutilizar, no reconstruir.**
- `SellForm` (/market/sell) requiere que la cuenta tenga la wallet a la que paga el endpoint
- `My listings` muestra los listings que pagan a tus wallets vinculadas
- `SellerHooks` permite gestionarlos

**Regla de ownership**: "paga a una wallet vinculada a esta cuenta", no comparación cruda de campos.

**Sección 6** pasa a: documentar gaps en ese flujo (si los hay) y asegurar que el onboarding vincule la wallet correctamente.

---

## 7. Archivos a Tocar (solo ombu, con correcciones)

| Archivo | Qué hacer |
|---------|-----------|
| `ombu.permissions.yml` | Añadir 4 permisos + `access dashboard` genérico |
| `ombu.routing.yml` | Rutas: `/dashboard`, `/register`, `/seller/onboarding`, tabs en `/my-listings/*` |
| `ombu.services.yml` | Tag `ombu.dashboard_card` + `DashboardService` |
| `src/Dashboard/DashboardService.php` | Nuevo servicio abstracto |
| `src/Dashboard/DashboardCardBuilderInterface.php` | Interface para builders |
| `src/Dashboard/Builder/*.php` | Builders admin (wrap Vitals blocks) + sellers (listings, sales) |
| `src/Controller/DashboardController.php` | Refactor: un controlador, 3 métodos (overview, admin, seller) |
| `src/Form/SellerOnboardingForm.php` | Multistep form (3 pasos: address, pricing, perfil) — **sin field_seller_key** |
| `src/Form/ListingForm.php` | Extiende CommerceProductForm, validaciones + owner auto |
| `src/EventSubscriber/SellerAccessSubscriber.php` | `hook_entity_access` para create/update own (wallet vinculada) |
| `src/Hook/UserHooks.php` | **Eliminar** `hook_user_insert` grant role (aprobación manual) |
| `config/install/views.view.my_listings.yml` | Add header "Add listing", displays para tabs (sales, wallet, profile) |
| `config/install/views.view.ombu_sales.yml` | Display "Mis ventas" con filtro contextual por seller |
| `ombu.install` | Update hooks para nuevos views, displays, permisos (export a config/sync) |
| `ombu.info.yml` | Dependencies OK (wallet_auth ya está) |

> **Nota**: Config en config/install no llega a producción; cada cambio necesita update hook en `ombu.install` y export a `config/sync`.

---

## 8. UX Mínimo Viable

```
1. Usuario llega a /market → "Vender" → /register
2. Conecta wallet (MetaMask/Phantom) O pone email
3. Onboarding 3 pasos → address, pricing, perfil
4. Staff aprueba → role `seller`
5. /my-listings → "Add listing" → form → "Publicar" (queda draft)
6. Staff aprueba listing → published
7. Listing sale en /market
8. Usuario ve ventas en /my-listings/sales
```

---

## 9. Estimación (actualizada)

| Componente | Complejidad | Notas |
|------------|-------------|-------|
| DashboardService + builders | Media | Nuevo patrón, reutiliza Vitals existente |
| Permisos + routing | Baja | Solo YAML |
| Onboarding form | Media | Multistep + wallet_auth integration (solo address) |
| Listing form | Baja | Extiende CommerceProductForm |
| Access control | Media | Entity access subscriber (wallet vinculada) |
| my_listings view tabs | Baja | Config view + display nuevo para sales |
| Claim/ownership | Baja | Ya existe, documentar gaps |
| Update hooks + config sync | Media | Requerido para producción |

**Total**: ~10-12 archivos PHP nuevos + config YAML + update hooks. Sin tocar x402_pay, wallet_auth, Commerce core.

---

## 10. Próximos Pasos Inmediatos (orden de build, cada uno task cerrada)

1. **(a) Gap list del flow sell/claim existente** — auditar SellForm, My listings, SellerHooks; documentar qué falta
2. **(b) Dashboard interface + 2 seller cards** — `DashboardService`, `DashboardCardBuilderInterface`, builders para "Mis Listings" y "Mis Ventas"
3. **(c) Admin cards wrapping Vitals** — migrar bloques de `Vitals` a builders taggeados (`stop`, `sales`, `search`, `cron`, `imports`, `screening`, `wallet_changes`, `errors`, `moderation`, `blog`)
4. **(d) Email registration con aprobación manual** — `/register`, onboarding (address, pricing, perfil), staff approval → role `seller`

---

## 11. Notas Técnicas Críticas (del review)

1. **Sin `field_seller_key`** — Los vendedores nunca entregan clave; solo address que `wallet_auth` prueba con firma
2. **Tagged services en YAML** — No hay `#[TaggedService]` attribute en Drupal; usar `tags: [{ name: ombu.dashboard_card }]` en `ombu.services.yml` + `!tagged_iterator`
3. **Update hooks obligatorios** — Views, displays, permisos en `config/install` no llegan a prod sin update hook en `ombu.install` + export a `config/sync`
4. **Mail** — Registro email depende de SMTP; producción usa Proton SMTP (`deploy/settings.prod.php`); cambio de settings, no código
5. **Aprobación manual** — Staff aprueba vendedor (role `seller`) y cada listing (draft → published); no auto-publish, no badge "verified" para auto-registrados

---

*Análisis consolidado con correcciones del review (Claude Code, 2026-12-11). Todos los campos, servicios y pago ya existen; solo falta la capa de "site building" para exponerlo al usuario final.*