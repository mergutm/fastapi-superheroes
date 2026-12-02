# Atajos Apache + PHP — referencia rápida

Cheat sheet del proyecto **API Super Heroes** (Apache + PHP consumiendo la API FastAPI).
Todos los ejemplos provienen de `php/src/` (`index.php`, `superhero.php`, `api.php`).

```text
navegador ──HTTP──▶ Apache + PHP (estudiantes_web :8081) ──cURL/JSON──▶ FastAPI (estudiantes_api :8000) ──SQL──▶ MySQL (db)
```

---

## 1. El contenedor web (`docker-compose.yml`)

```yaml
  web:
    build: ./php
    container_name: estudiantes_web
    restart: unless-stopped
    environment:
      API_URL: http://api:8000
    ports:
      - "8081:80"
    depends_on:
      - api
```

### Qué hace cada parámetro

| Parámetro | Valor aquí | Explicación |
|---|---|---|
| `build` | `./php` | Construye con `php/Dockerfile` (imagen `php:8.3-apache` + código + Bootstrap local). |
| `container_name` | `estudiantes_web` | Nombre fijo del contenedor. |
| `environment` | `API_URL: http://api:8000` | URL base de la API. La lee `api.php` con `getenv('API_URL')`. `api` es el DNS interno del servicio en la red de compose (no `localhost`). |
| `ports` | `"8081:80"` | `host:contenedor`. Apache escucha en el **80 interno**; se publica en `http://localhost:8081`. |
| `depends_on` | `- api` | Arranca después de la API (sin healthcheck: solo orden de arranque). |
| `restart` | `unless-stopped` | Reinicia si falla, no si lo detienes a mano. |

A diferencia del servicio `api`, aquí **no** hay volume ni `--reload`: cambiar el PHP requiere
`docker compose up -d --build web` (la imagen trae el código con `COPY`).

### El Dockerfile que lo respalda

```dockerfile
FROM php:8.3-apache                       # Apache + mod_php integrados, listo para servir
ENV BOOTSTRAP_VERSION=5.3.3

# Bootstrap descargado EN BUILD y guardado dentro del contenedor (sin CDN en runtime)
RUN mkdir -p /var/www/html/assets/bootstrap \
    && curl -fsSL "https://github.com/twbs/bootstrap/releases/download/v${BOOTSTRAP_VERSION}/bootstrap-${BOOTSTRAP_VERSION}-dist.zip" -o /tmp/bootstrap.zip \
    && unzip -q /tmp/bootstrap.zip -d /tmp \
    && cp -r "/tmp/bootstrap-${BOOTSTRAP_VERSION}-dist/css" /var/www/html/assets/bootstrap/css \
    && cp -r "/tmp/bootstrap-${BOOTSTRAP_VERSION}-dist/js" /var/www/html/assets/bootstrap/js

COPY src/ /var/www/html/                  # index.php, superhero.php, api.php
```

- `/var/www/html` es el *DocumentRoot* por defecto de esta imagen: lo que se copia ahí se sirve.
- `curl -fsSL` → **f**alla silencioso desactivado (errores visibles), sigue re**s**direcciones, **S**SL, **L**istado silencioso.
- Las páginas enlazan `assets/bootstrap/css/bootstrap.min.css` **local**: funcionan sin internet.
- `php:8.3-apache` ya incluye la extensión **cURL** (la usa `api.php`).

---

## 2. PHP usado en el proyecto

### 2.1 Entrada: superglobals y validación

```php
$_SERVER['REQUEST_METHOD'] === 'POST'     // método de la petición ('GET' | 'POST')
$_GET['nombre']                            // parámetros de URL (?nombre=...)
$_POST['poderes']                          // campos enviados por formulario POST

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);  // 73 → 73; "abc" → false; ausente → null
```

- `filter_input(..., FILTER_VALIDATE_INT)` es la forma segura de leer ids: nunca inyecta basura en la URL de la API.
- `isset($_GET['nombre'])` distingue "no llegó" de "llegó vacío".
- Compatibilidad `null coalescing` y "falsy-or":

```php
$valor = $_GET[$campo] ?? '';              // ?? : usa '' si la clave no existe (sin warning)
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);   // ?: : si es falsy, prueba el siguiente
```

### 2.2 Salida segura (XSS)

```php
function h(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}
// uso:  <?= h($hero['superhero_name']) ?>
```

- **Todo dato que viene de la BD/usuario y se imprime pasa por `h()`**: convierte `<`, `>`, `"`, `'`, `&` en entidades HTML. Un superhéroe llamado `<script>` se imprimiría como texto, no se ejecutaría.
- `<?= … ?>` es el *echo* corto; los números se imprimen con cast `(int)` directamente: `<?= (int) $hero['id'] ?>`.

### 2.3 Consumir la API con cURL (`api.php`)

```php
function api_request(string $method, string $path, ?array $data = null): array
{
    $baseUrl = rtrim(getenv('API_URL') ?: 'http://api:8000', '/');   // quita '/' final
    $ch = curl_init($baseUrl . $path);        // handle + URL destino
    $opts = [
        CURLOPT_CUSTOMREQUEST  => $method,    // 'GET' | 'POST' | 'PUT' | 'DELETE'
        CURLOPT_RETURNTRANSFER => true,       // devolver respuesta como string (no imprimirla)
        CURLOPT_CONNECTTIMEOUT => 5,          // segundos para conectar
        CURLOPT_TIMEOUT        => 10,         // segundos totales de la petición
        CURLOPT_FOLLOWLOCATION => true,       // seguir redirecciones 3xx
    ];
    if ($data !== null) {                     // body JSON solo cuando hay datos
        $opts[CURLOPT_POSTFIELDS] = json_encode($data);
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json', 'Accept: application/json'];
    }
    curl_setopt_array($ch, $opts);

    $body   = curl_exec($ch);                                     // ejecuta; false si falla red
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);    // código HTTP (200, 404…)
    $error  = curl_error($ch);                                    // mensaje del fallo de red
    curl_close($ch);                                              // libera el handle

    if ($body === false) {
        throw new RuntimeException('No se pudo conectar con la API: ' . $error);
    }
    $data = json_decode($body, true);         // true → arrays asociativos (no objetos)
    if ($status !== 200) {
        throw new RuntimeException($data['detail'] ?? 'Error de la API (HTTP ' . $status . ')');
    }
    return $data;
}
```

- El `detail` del error es el que lanza `HTTPException` en FastAPI → el mensaje llega al usuario.
- `try { … } catch (RuntimeException $e)` en las páginas: la web no muere si la API se cae.
- `json_encode(['power_ids' => $powerIds])` produce el body `{"power_ids":[1,2,3]}` que espera el `PUT`.

### 2.4 Formularios y flujo POST → Redirect → GET (PRG)

```php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_poderes'])) {
    ...
    api_request('PUT', '/superheros/' . $id . '/poderes', ['power_ids' => $powerIds]);
    header('Location: superhero.php?id=' . $id . '&guardado=1');   // redirección 302
    exit;                                                          // sin exit seguiría ejecutando
}
```

- `header('Location: …')` **debe** ir antes de cualquier HTML; `exit` corta el script.
- Tras redirigir con GET, `?guardado=1` solo pinta la alerta de éxito → recargar (F5) no reenvía el POST.
- Campos ocultos para pasar contexto en el form:

```html
<input type="hidden" name="id" value="<?= (int) $hero['id'] ?>">
<input type="hidden" name="eliminar_poder" value="1">
<input type="hidden" name="power_id" value="<?= (int) $p['id'] ?>">
```

- Checkboxes con nombre en corchetes → llegan como **array**:

```html
<input type="checkbox" name="poderes[]" value="<?= (int) $p['id'] ?>" <?= $marcado ? 'checked' : '' ?>>
```

```php
$powerIds = array_values(array_unique($powerIds));   // quita duplicados y reindexa 0..n-1
```

### 2.5 Arrays: utilidades usadas

```php
$marcados  = array_column($hero['powers'], 'id');          // extrae una columna de un array de arrays
in_array((int) $p['id'], $poderesHeroe, true)              // true = comparación estricta (int===int)
$poderes = (array) ($_POST['poderes'] ?? []);              // castea a array lo que venga
min(100, (int) $att['attribute_value'])                    // tope para el ancho de la barra de progreso
count($resultados)                                         // nº de coincidencias
```

### 2.6 Plantillas: sintaxis alternativa de control + short echo

```php
<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= h($error) ?></div>
<?php elseif (is_array($resultados)): ?>
    <?php foreach ($resultados as $r): ?>
        <tr><td><?= (int) $r['id'] ?></td> ... </tr>
    <?php endforeach; ?>
<?php endif; ?>
```

- `if: … endif;`, `foreach: … endforeach;` legibles mezclados con HTML (evita llaves perdidas).
- Interpolación de strings con `.`: `'/superheros/' . $id . '/poderes/' . $powerId`.

### 2.7 Bootstrap local y componentes usados

```html
<link rel="stylesheet" href="assets/bootstrap/css/bootstrap.min.css">   <!-- local, no CDN -->
<script src="assets/bootstrap/js/bootstrap.bundle.min.js"></script>     <!-- bundle incluye Popper -->
```

| Componente | Atributos clave |
|---|---|
| Modal | botón: `data-bs-toggle="modal" data-bs-target="#modalPoderes"`; el div: `class="modal fade" id="modalPoderes"` |
| Cerrar modal | `data-bs-dismiss="modal"` (botones Cancelar y `btn-close` de la cabecera) |
| Modal con scroll | `modal-dialog-scrollable` (lista de 167 poderes) |
| Badge de poder con × | `badge text-bg-primary` + `btn-close btn-close-white` como submit del mini-form |
| Alertas | `alert alert-success` / `alert alert-danger`; tarjetas `card`, tabla `table table-striped table-hover` |

### 2.8 Probar con curl

```bash
curl "localhost:8081/index.php?superheroe=batman"              # búsqueda por GET
curl -i -X POST localhost:8081/superhero.php \
     -d 'id=73&eliminar_poder=1&power_id=1'                    # espera HTTP/1.1 302 + Location
curl -X POST localhost:8081/superhero.php \
     -d 'id=73&guardar_poderes=1&poderes[]=1&poderes[]=6'      # checkboxes como arrays
```

`-d` envía `application/x-www-form-urlencoded` (lo mismo que un `<form method="post">`).

---

## 3. Comandos útiles del contenedor

| Comando | Para qué |
|---|---|
| `docker compose up -d --build web` | Reconstruir tras cambiar PHP o el Dockerfile. |
| `docker compose logs -f web` | Ver el access/error log de Apache en vivo. |
| `docker compose exec web ls /var/www/html` | Ver qué quedó copiado dentro del contenedor. |
| `docker compose exec web php -m` | Extensiones cargadas (curl, etc.). |
