# Gestión de convenios · UNLPam

Aplicación web para registrar convenios, gestionar sus participantes y documentos, y seguir el circuito de revisión y firma. El frontend usa React con Next.js (`frontend/`), y la API usa Laravel con SQLite (`api/`).

## Instalación desde un clon limpio

Se necesita Git, PHP 8.4 con PDO SQLite, Composer, Node.js 22.12 o posterior y npm. Los ejemplos usan PowerShell.

```powershell
git clone https://github.com/orellano999/proyecto_pow_2026.git
cd proyecto_pow_2026
cd api
Copy-Item .env.example .env
composer install
php artisan key:generate
New-Item -ItemType File database/database.sqlite
php artisan migrate --seed
cd ../frontend
npm ci
cd ..
```

La instalación crea una base SQLite local y cuatro cuentas ficticias. Si ya preparaste esta copia, pasá directamente al arranque y conservá tu archivo `api/.env` y tu base.

## Arranque diario en dos terminales

Abrí ambas terminales en la raíz del repositorio y dejalas corriendo durante la evaluación.

**Terminal 1 · API Laravel**

```powershell
cd api
composer run serve:api
```

El script inicia Laravel en el puerto 8000 y configura el límite de carga para los PDF de hasta 20 MiB. Podés consultar los endpoints en [Swagger UI](http://127.0.0.1:8000/api/documentation).

**Terminal 2 · Interfaz React con Next.js**

```powershell
cd frontend
npm run dev
```

Abrí [la aplicación en localhost:3000](http://localhost:3000) e ingresá con una de las cuentas de abajo. Next.js reenvía los pedidos a `/api/*` a Laravel en el puerto 8000. Si cambiás el puerto de la API, copiá `frontend/.env.example` a `frontend/.env.local`, ajustá `LARAVEL_API_ORIGIN` y reiniciá Next.js.

## Demostración offline

Para probar una recarga sin conexión, dejá Laravel corriendo y ejecutá desde la raíz:

```powershell
npm --prefix frontend run build
```

Abrí [la versión compilada en el puerto 8000](http://127.0.0.1:8000) e iniciá sesión como gestor. Esta versión sirve la interfaz y la API desde el mismo origen y registra el service worker.

1. Creá o abrí un convenio de Ingeniería en borrador mientras tenés conexión.
2. En las herramientas del navegador, seleccioná **Red → Offline**. En **Editar borrador**, cambiá las notas y guardá.
3. Recargá la pestaña. En **Pendientes** debe seguir figurando el cambio.
4. Restablecé la conexión. Esperá **Todo está al día**, volvé a abrir la ficha y verificá las notas guardadas.

## Cuentas ficticias

Contraseña inicial común del seeder: `Password123!`.

| Cuenta | Función | Alcance |
| --- | --- | --- |
| admin@unlpam.edu.ar | Administración | Global |
| gestor.fing@unlpam.edu.ar | Gestión | Ingeniería |
| revisor@unlpam.edu.ar | Revisión | Rectorado |
| consulta.fing@unlpam.edu.ar | Consulta | Ingeniería |

El revisor de demostración no tiene acceso a Ingeniería. Para una demostración completa de revisión con esa cuenta, usar un convenio de Rectorado creado por administración. No compartir estas credenciales fuera de una demostración local.

## Recorrido funcional

En **Convenios**, escribí un código, título, objeto, resolución o expediente y pulsá **Buscar**. Podés combinarlo con estado, tipo, unidad y fechas de vencimiento (ambos extremos incluidos). Con conexión, Laravel filtra todos los convenios visibles antes de paginarlos. Sin conexión, la consulta usa las páginas que ese usuario ya guardó en el dispositivo.

**Exportar a CSV** descarga una planilla CSV de todos los resultados de la búsqueda aplicada, incluidas sus demás páginas. Para exportar una selección distinta, cambiá los filtros y volvé a pulsar **Buscar**. Hay un [ejemplo con dos convenios ficticios](docs/ejemplo-convenios.csv). La API documenta los filtros en **Convenios** en [Swagger UI](http://127.0.0.1:8000/api/documentation): `GET /api/v1/agreements` y `GET /api/v1/agreements/export/csv`.

Con una sesión de administración y conexión, abrí **Usuarios** en el menú lateral. El directorio muestra rol, alcance y estado. Desde **Nuevo usuario** se crean cuentas activas de gestor, revisor o consulta. Gestor y consulta requieren una unidad activa. Para un revisor elegí su unidad o seleccioná explícitamente el alcance global.

1. Crear un convenio como borrador.
2. Abrir **Circuito**, agregar instituciones y registrar sus firmantes. La marca UNLPam solo se admite una vez por convenio.
3. Vincular, si corresponde, un antecedente autorizado. Se admite uno; las asociaciones generales están fuera del alcance. Se validan compatibilidad y ausencia de ciclos. El antecedente no se modifica.
4. Agregar participaciones, documentos y datos generales.
5. Desde **Circuito**, enviar a revisión con fundamento.
6. Registrar y resolver observaciones. El gestor autorizado puede responder y cerrar la observación.
7. Aprobar: se exigen dos instituciones distintas por nombre normalizado, una marcada como UNLPam, y ausencia de observaciones pendientes.
8. Registrar firma con fecha y fundamento. Los archivos PDF tienen su revisión administrativa independiente.
9. Administración puede finalizar o registrar abandono desde Firmado, con motivo y fecha efectiva no futura ni anterior al inicio. Graduación no significa incumplimiento. El archivo posterior conserva esa fecha.
10. Consultar el historial de transiciones en **Circuito**. El día de vencimiento cuenta como vigente en Argentina; después aparece un aviso de confirmación pendiente, sin cierre ni renovación automáticos.

No se incorporó una lista universal de documentos ni una cantidad obligatoria de firmantes por instrumento: esos requisitos siguen pendientes de confirmación. Registrar una firma en el sistema no firma criptográficamente el PDF.

## Sin conexión

Abrir previamente cada ficha y sección que se quiera consultar. Descargar previamente los PDFs necesarios. Se guardan localmente ediciones de borrador, participaciones, PDFs y observaciones. Los pendientes se separan por cuenta y conservan su identificación al reintentar; un conflicto detiene los envíos posteriores de ese convenio.

Alta de convenios, partes, firmantes, antecedentes, cambios de estado y resoluciones requieren conexión. Al vencer el token se requiere login antes de sincronizar. Los datos locales dependen del almacenamiento del navegador: borrar los datos del sitio elimina pendientes y copias locales. Para usar estas capacidades fuera del servidor local se necesita HTTPS.

## Verificaciones

Desde la raíz del repositorio, con Google Chrome instalado para las pruebas de navegador, ejecutá:

```powershell
composer --working-dir=api run test
npm --prefix frontend run build
npm --prefix frontend run test:browser
npm --prefix frontend run test:integration
```

- PHPUnit utiliza SQLite en memoria; prueba permisos, invariantes, versiones, auditoría y reintentos.
- `test:browser` prueba la interfaz y offline con respuestas simuladas.
- `test:integration` usa Chrome, la API real y una SQLite temporal en `storage/framework/testing`. Migra y carga datos ficticios en esa base; no utiliza `database/database.sqlite`. Ejecutarlo sin otros procesos ocupando el puerto 18766. El archivo temporal se elimina al terminar normalmente.
- Las pruebas integrales verifican el circuito de estados y que una edición offline sobreviva a una recarga y llegue a la API al reconectar.

Para ejecutar la limpieza periódica de tokens vencidos y PDFs rechazados, usá `php artisan schedule:work` en otra terminal desde `api/`.

## Límites pendientes

Ver [CHECKLIST-ENTREGA.md](api/CHECKLIST-ENTREGA.md). Aún faltan alertas contractuales completas, interfaz de baja lógica y consulta integral de auditoría. La aprobación se protege en la aplicación; todavía no están todas sus invariantes impuestas directamente en SQLite. No hay un catálogo normalizado global de instituciones. No se ofrecen borrados físicos de información de negocio desde la interfaz.

No considerar la aprobación de las pruebas como aceptación de requisitos institucionales todavía no definidos.
