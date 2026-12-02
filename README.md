# Ayuki Japanese Fusion Food

Aplicación web en PHP y MariaDB para consultar la carta, hacer pedidos, solicitar reservas y gestionar la operación desde un panel de personal.

## Estructura

| Carpeta | Contenido |
| --- | --- |
| `public/` | Páginas PHP, API, JavaScript, estilos e imágenes. Es la raíz pública. |
| `src/` | Módulos de carta, pedidos, reservas, cuentas y acceso a datos. |
| `config/` | Variables de entorno y valores del restaurante. |
| `bootstrap.php` | Punto de arranque compartido por las páginas y los scripts. |
| `database/` | Esquema y datos iniciales del catálogo. |
| `scripts/` | Herramientas para iniciar el servidor local y crear administradores. |
| `docs/` | Referencias del proyecto y fuentes de imágenes. |

## Configuración local

1. Instala PHP 8.2 o superior con `pdo_mysql`, `mbstring` y `fileinfo`, y MariaDB. En Windows puedes usar XAMPP.
2. Inicia MariaDB (botón **MySQL** en XAMPP). En phpMyAdmin, abre **Importar** e importa [install.sql](database/install.sql) una vez en una instalación nueva. El script crea y selecciona la base `ayuki_desarrollo`.
3. Desde la raíz del repositorio, ejecuta uno de estos comandos para iniciar el servidor.

   **Windows con PowerShell**

   ```powershell
   C:\xampp\php\php.exe -S 127.0.0.1:8091 -t public
   ```

   **Cualquier sistema con PHP en PATH**

   ```sh
   php -S 127.0.0.1:8091 -t public
   ```

4. Abre [la página local](http://127.0.0.1:8091/). Para acceder al [panel de personal](http://127.0.0.1:8091/admin.php), genera una cuenta en otra terminal:

   ```sh
   php scripts/crear-admin.php tu_usuario
   ```

   En Windows, si PHP no está en PATH, usa `C:\xampp\php\php.exe` en lugar de `php`. Guarda la contraseña que imprime el comando y configura los horarios de reservas en el panel.

### Variables de entorno

Define estas variables en la terminal antes de iniciar PHP si tu instalación usa otros valores. En PowerShell, por ejemplo, `$env:AYUKI_DB_PORT = '3307'`.

| Variable | Valor local predeterminado |
| --- | --- |
| `AYUKI_DB_HOST` | `localhost` |
| `AYUKI_DB_PORT` | `3306` |
| `AYUKI_DB_NAME` | `ayuki_desarrollo` |
| `AYUKI_DB_USER` | `root` |
| `AYUKI_DB_PASS` | Vacío (XAMPP local) |

### Recuperar una cuenta del panel

Un operador con acceso al servidor puede ejecutar `php scripts/restablecer-admin.php tu_usuario` desde una terminal privada. El comando genera una clave nueva para una cuenta activa y sus sesiones anteriores se invalidan en la siguiente petición. El titular puede cambiar esa clave desde el panel.

### Actualizar una instalación existente

Respalda la base y ejecuta [la migración de integridad de pagos](database/migrations/20261202_payment_single_target.sql) sobre la base que ya usa Ayuki. Cada cobro deberá pertenecer a un pedido o una reserva. Una instalación nueva ya incluye esta regla.

Al actualizar el código, las sesiones de personal existentes requieren iniciar sesión de nuevo.

La [migración de estructura para restaurantes](database/migrations/20261202_restaurant_structure.sql)
crea el registro de negocios y sedes, y registra Ayuki con su primera sede.
Esta estructura todavía requiere conectar los permisos, las consultas y las operaciones
con cada restaurante y sede antes de incorporar otro negocio.

## Trabajar en equipo con GitHub

1. Crea un repositorio privado y vacío en GitHub. Desde la raíz, agrega su URL y publica la rama principal.

   ```sh
   git remote add origin https://github.com/TU-USUARIO/ayuki.git
   git push -u origin main
   ```

2. Invita a tus compañeros como colaboradores. Cada uno clona el repositorio e instala su propia base con los pasos anteriores.
3. Para cada tarea, actualicen `main`, creen una rama, suban sus cambios y abran un pull request hacia `main`.

   ```sh
   git switch main
   git pull --ff-only
   git switch -c mejora/nombre-de-la-tarea
   git add <archivos>
   git commit -m "Describe el cambio"
   git push -u origin mejora/nombre-de-la-tarea
   ```

El repositorio comparte el código. La aplicación necesita un servidor con PHP y MariaDB, con `public/` como raíz pública. La procedencia de las fotos está en [Fuentes-imagenes.txt](docs/Fuentes-imagenes.txt).
