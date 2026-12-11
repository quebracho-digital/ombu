# Plan: User Shop — Wallet/Email Registration, Permissions, Seller Dashboard

## Objetivo
Que cualquier usuario (wallet o email) pueda registrarse, convertirse en vendedor y gestionar sus propios listings desde un dashboard, igual que Quebracho o un importador verificado.

---

## 1. Registro Unificado (Wallet + Email)

### Flujo actual
- **Wallet**: `wallet_auth` → SIWX → crea cuenta Drupal + vincula wallet (`wallet_auth` lo hace)
- **Email**: Drupal core registration → email verification

### Qué falta
| Paso | Acción | Dónde |
|------|--------|-------|
| 1 | Ruta única `/register` que detecta wallet conectado o muestra form email | `ombu.routing.yml` + controller |
| 2 | Si wallet: `wallet_auth` crea cuenta + `user_role_grant('seller')` | `wallet_auth` hook o `SellerSubscriber` |
| 3 | Si email: registro estándar + `user_role_grant('seller')` tras verificación | `hook_user_insert` |
| 4 | Onboarding vendedor (multistep form) → guarda `field_seller_key/address`, `field_x402_price`, perfil | Nuevo form `SellerOnboardingForm` |

### Onboarding Vendedor (3 pasos)
1. **Wallet/Address**: Elegir clave existente o address frío (EVM/Solana) → guarda en `field_seller_key` / `field_seller_address`
2. **Pricing**: Red por defecto + currency (x402 price field settings)
3. **Perfil**: Descripción + links (campos `field_description`, `field_links` ya existen en user)

---

## 2. Permisos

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
```

### Roles
- `seller` (se otorga en onboarding) → tiene los 4 permisos arriba
- `admin` → hereda todo

### Access Control en Listing
```php
// En hook_entity_access o ListingAccessControlHandler
// 'create' → seller role
// 'update' → owner (field_seller_key/address coincide con current user)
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

### Arquitectura

```php
// src/Dashboard/DashboardService.php
final class DashboardService {
  public function __construct(
    private readonly iterable $cardBuilders,  // tagged services 'dashboard.card_builder'
    private readonly AccountProxyInterface $currentUser,
  ) {}

  public function build(): array {
    $cards = [];
    foreach ($this->cardBuilders as $builder) {
      if ($builder->permission() && !$this->currentUser->hasPermission($builder->permission())) {
        continue;
      }
      $cards[] = $builder->build();
    }
    usort($cards, fn($a, $b) => $a['weight'] <=> $b['weight']);
    return $cards;
  }
}

// Cada builder es un servicio tagged:
#[TaggedService('dashboard.card_builder', 'seller_listings')]
final class SellerListingsCardBuilder {
  public function permission(): ?string { return 'view own listings'; }
  public function weight(): int { return 10; }
  public function build(): array { ... }
}

#[TaggedService('dashboard.card_builder', 'admin_sales')]
final class AdminSalesCardBuilder {
  public function permission(): ?string { return 'view ombu dashboard'; }
  public function weight(): int { return 10; }
  public function build(): array { ... }
}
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
| **Botón "Claim" en listings ajenos** | Field handler en view → si `field_source != 'ours'` y wallet coincide → action link |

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
- Admin queue opcional: `hook_entity_insert` → notifica a moderadores si first listing

---

## 6. Verificación de Propiedad (para importados)

### Caso: usuario reclama listing importado
1. Listing tiene `field_source` = 'circle'/'bazaar'/'payai' y `field_provider_term` → proveedor
2. Usuario demuestra control de wallet del listing:
   - Firma mensaje con la wallet del `field_seller_address` / `field_seller_key`
   - `wallet_auth` ya tiene lógica de firma
3. Si coincide → transfiere ownership:
   - `$listing->setOwner($user)->save()`
   - Cambia `field_source` a 'ours' (opcional)
   - Usuario entra en flujo vendedor normal

---

## 7. Archivos a Tocar (solo ombu)

| Archivo | Qué hacer |
|---------|-----------|
| `ombu.permissions.yml` | Añadir 4 permisos + `access dashboard` genérico |
| `ombu.routing.yml` | Rutas: `/dashboard`, `/register`, `/seller/onboarding`, tabs en `/my-listings/*` |
| `src/Dashboard/DashboardService.php` | Nuevo servicio abstracto + tag `dashboard.card_builder` |
| `src/Dashboard/CardBuilderInterface.php` | Interface para builders |
| `src/Dashboard/Builder/*.php` | Builders admin (stop, sales, search, etc.) + sellers (listings, sales, wallet, profile) |
| `src/Controller/DashboardController.php` | Refactor: un controlador, 3 métodos (overview, admin, seller) |
| `src/Form/SellerOnboardingForm.php` | Multistep form (3 pasos) |
| `src/Form/ListingForm.php` | Extiende CommerceProductForm, validaciones + owner auto |
| `src/EventSubscriber/SellerAccessSubscriber.php` | `hook_entity_access` para create/update own |
| `src/Hook/UserHooks.php` | `hook_user_insert` → grant seller role tras email verify |
| `config/install/views.view.my_listings.yml` | Add header "Add listing", displays para tabs (sales, wallet, profile) |
| `config/install/views.view.ombu_sales.yml` | Display "Mis ventas" con filtro contextual por seller |
| `ombu.info.yml` | Dependencies OK (wallet_auth ya está) |

---

## 8. UX Mínimo Viable

```
1. Usuario llega a /market → "Vender" → /register
2. Conecta wallet (MetaMask/Phantom) O pone email
3. Onboarding 3 pasos → wallet/address, pricing, perfil
4. /my-listings → "Add listing" → form → "Publicar"
5. Listing sale en /market con badge "Vendedor verificado"
6. Usuario ve ventas en /my-listings/sales
```

---

## 9. Estimación

| Componente | Complejidad | Notas |
|------------|-------------|-------|
| DashboardService + builders | Media | Nuevo patrón, pero reutiliza Vitals existente |
| Permisos + routing | Baja | Solo YAML |
| Onboarding form | Media | Multistep + wallet_auth integration |
| Listing form | Baja | Extiende CommerceProductForm |
| Access control | Media | Entity access subscriber |
| my_listings view tabs | Baja | Config view + display nuevo para sales |
| Reclamo importados | Media | Firma wallet + ownership transfer |

**Total**: ~10-12 archivos PHP nuevos + config YAML. Sin tocar x402_pay, wallet_auth, Commerce core.

---

## 10. Próximos Pasos Inmediatos

1. Crear `ombu.permissions.yml` con 4 permisos + `access dashboard`
2. Scaffold `DashboardService` + `CardBuilderInterface` + tag
3. Migrar `Vitals` blocks a builders taggeados (admin)
4. Crear builders seller (listings, sales, wallet, profile)
5. Refactor `DashboardController` → 3 entry points
6. Scaffold `SellerOnboardingForm` con `drush generate form-multistep`
7. Añadir rutas en `ombu.routing.yml`
8. Access subscriber para create/update own listing
9. Extender view `my_listings`: header "Add listing" + displays tabs
10. Test manual: wallet → onboarding → create listing → dashboard

---

*Generado desde análisis de código ombu (tasks A-E completados). Todos los campos, servicios y pago ya existen; solo falta la capa de "site building" para exponerlo al usuario final.*
---

## Review (Claude Code, 2026-12-11) — read this before implementing

Corrections that override the sections above:

1. **Sellers never give a key.** Drop "choose an existing key" from onboarding (section 1) and any write to `field_seller_key` by users. The terms say sellers' payment keys are never stored on the site. A self-service seller gives only the address that gets paid, proven by `wallet_auth` (a signed, linked wallet).
2. **Ownership and claiming already exist; reuse them, don't rebuild.** SellForm (/market/sell) requires the account to hold the wallet the endpoint pays; My listings shows the listings that pay to your wallets, and SellerHooks lets you manage them. That is the claim of an imported listing. Section 6 becomes: document it and fill gaps, if any, in that flow. Ownership rule stays "pays to a wallet linked to this account", not a raw field comparison.
3. **Sellers are approved by hand** (Leo, 2026-12-11). No automatic `seller` role on registration (section 1, steps 2 and 3; `UserHooks` in section 7 goes). New listings stay unpublished until staff approve them, as SellForm already does. No "verified seller" badge for self-registered sellers: verified keeps its current meaning.
4. **Use only APIs that exist.** There is no `#[TaggedService]` attribute in Drupal: tag services in `ombu.services.yml` (`tags: [{ name: ombu.dashboard_card }]`) and collect them with `!tagged_iterator`. Do not rely on `drush generate` commands without checking they exist. Before using a class, attribute or hook, find it in web/core or web/modules/contrib.
5. **Config for existing sites.** New views, displays or permissions in config/install do not reach production: each also needs an update hook in ombu.install (as earlier ones do) and an export to config/sync.
6. **Mail.** Email registration depends on the site sending mail. Production sends through SMTP (`deploy/settings.prod.php`); Leo wants Proton's SMTP. That is a settings change, not part of this plan.
7. **Dashboard (kept, Leo asked for it):** one concept, admin and seller each get their own. Start small: an interface plus tagged card services, the admin cards wrapping the existing Vitals blocks without rewriting them, and seller cards for My listings and My sales. No new public routes beyond what My listings already has.

Order to build, each a closed task: (a) the gap list of the existing sell/claim flow; (b) dashboard interface + 2 seller cards; (c) admin cards wrapping Vitals; (d) email registration with manual approval.
