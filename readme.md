# Quiero Viajes

[![Version](https://img.shields.io/badge/version-0.5.8-blue.svg)](https://github.com/yaeru/QuieroViajes)
[![WordPress](https://img.shields.io/badge/WordPress-%3E%3D%206.0-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D%207.4-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-GPLv2-green.svg)](LICENSE)
[![Demo](https://img.shields.io/badge/demo-viajes.quierohacertuweb.com-brightgreen)](https://viajes.quierohacertuweb.com)

Plugin de WordPress para la gestión de viajes corporativos y servicios de remis/traslados.

Permite administrar viajes, pasajeros, conductores y empresas desde un solo lugar, con cálculo automático de distancias e importes, panel propio para cada rol en el frontend y soporte para Google Maps u OpenStreetMap.

**Versión actual:** 0.5.8

**Demo:** [viajes.quierohacertuweb.com](https://viajes.quierohacertuweb.com)

---

## Características principales

### Administración de viajes
- Gestión completa de viajes desde el panel de WordPress: origen, destino, fecha, hora, estado, pasajero, empresa, conductor y observaciones.
- Estados de viaje: pendiente, programado, en curso, finalizado y cancelado.
- Asignación de conductor y vehículo, con foto del vehículo y patente.
- Tabla de viajes con filtros y exportación a **CSV** y **Excel**.
- Widgets de resumen en el escritorio de WordPress.
- Historial y detalle de cada viaje.

### Roles y permisos

| Rol | Dónde trabaja | Qué puede hacer |
| --- | --- | --- |
| **Administrador** | Backend de WordPress y frontend | Configura ajustes, tarifas, mapas y notificaciones. Gestiona empresas, pasajeros y conductores. Crea, edita, asigna y autoriza viajes. Ve todos los viajes, exporta a CSV/Excel y tiene un perfil de prueba en el frontend. |
| **Empresa** | Solo frontend | Ve los viajes de su empresa y sus empleados. Crea viajes para sus empleados (quedan pendientes de autorización). Filtra viajes por período y consulta sus gastos. Edita su perfil. |
| **Pasajero** | Solo frontend | Solicita viajes, consulta su historial y el detalle de cada viaje, y edita su perfil. No accede al backend. |
| **Conductor** | Solo frontend | Ve únicamente los viajes asignados y autorizados (no los pendientes). Consulta recorrido, datos de contacto del pasajero y la empresa, y la foto del vehículo. No ve importes ni accede al backend. |

- Los roles **Empresa**, **Pasajero** y **Conductor** no acceden a `wp-admin`: el plugin los redirige al frontend.
- Cada empresa puede tener sus propios pasajeros/empleados asociados.

### Panel frontend por rol
Un único conjunto de páginas del frontend muestra las opciones que corresponden a cada usuario:

- **Ingresar** y **Registro** de pasajeros.
- **Mis viajes**: listado con estado, fecha, recorrido e importe.
- **Solicitar viaje**: búsqueda de dirección con sugerencias, cálculo automático de distancia e importe estimado.
- **Mi perfil**: datos personales, contraseña, foto y datos del conductor/vehículo según el rol.
- **Detalle del viaje**: recorrido, mapa, fecha, estado, conductor y vehículo, datos de contacto con botones de llamada y WhatsApp.

Comportamiento por rol:

- **Pasajero:** solicita viajes, consulta su historial y edita su perfil.
- **Empresa:** administra los viajes de sus empleados, crea viajes para un empleado, filtra por período (todo / últimos 15 días / últimos 30 días) y ve totales de gastos.
- **Conductor:** solo ve sus viajes asignados y autorizados (no los pendientes), sin importes, y accede a los datos de contacto del pasajero y la empresa.
- **Administrador:** puede usar el frontend con un perfil de prueba y también todo el backend.

Los viajes creados por una empresa quedan pendientes de autorización hasta que el administrador los revise/publica.

### Mapas configurables
En **Quiero Viajes > Ajustes > Mapa** se puede elegir el proveedor:

- **Google Maps:** autocompletado de direcciones y cálculo de distancia con Places + Distance Matrix. Requiere API Key.
- **OpenStreetMap:** mapas con Leaflet local, sugerencias con Nominatim y ruteo con OSRM. No requiere API Key.

Opciones adicionales:

- **Límite por país** configurable, por defecto **Argentina**, para evitar sugerencias en otros países.
- Pins diferenciados en el mapa: **A** (origen) y **B** (destino), con colores distintos.
- Direcciones abreviadas para mostrar, quitando país, códigos postales y jerarquías administrativas redundantes.
- Si origen y destino comparten provincia, esa provincia se oculta en la vista del viaje.

### Tarifas y cálculo de importes
- **Importe por kilómetro general** configurable.
- **Importe personalizado por empresa** que sobrescribe la tarifa general.
- **Tarifa plana** por viaje.
- **Adicional por viaje corto** configurable: umbral en kilómetros y monto adicional.
- **Gastos extra** por viaje (peajes, espera, estacionamiento, etc.).
- Resumen del cálculo en tiempo real al cargar origen, destino y tarifas.
- Recálculo en el servidor al guardar el viaje, para que el importe siempre quede consistente.

### Notificaciones por email
- Configuración del email de notificaciones en **Quiero Viajes > Ajustes > Notificaciones**.
- Envío de aviso al administrador cuando una empresa crea un viaje para revisión.
- Envío de avisos a los implicados cuando el administrador publica o actualiza un viaje.

### Diseño e integración
- Estilos propios del plugin que toman las variables de color de **Astra** cuando está activo, con colores de respaldo si se usa otro tema.
- Vistas responsivas para escritorio y móvil.
- Plantillas separadas para la vista de viaje, tarjetas de viaje, navegación y avisos, fáciles de personalizar.

---

## Instalación

1. Copiar la carpeta del plugin en `wp-content/plugins/quiero-viajes` (o instalar el ZIP desde WordPress).
2. Activar **Quiero Viajes** en *Plugins*.
3. El plugin crea automáticamente los roles y las páginas del frontend:
   - `/ingresar`
   - `/registro`
   - `/mis-viajes`
   - `/solicitar-viaje`
   - `/mi-perfil`
4. Entrar a **Quiero Viajes > Ajustes** y configurar:
   - Tarifas generales y adicionales.
   - Proveedor de mapa, país y credenciales.
   - Email de notificaciones.
5. Crear las empresas y conductores que se necesiten y asignar pasajeros a cada empresa.

Si se usa Google Maps, crear una API Key en Google Cloud habilitando:

- Maps JavaScript API
- Places API
- Distance Matrix API

Si se usa OpenStreetMap, no hace falta configurar ninguna clave: el plugin usa Leaflet local y los servicios públicos de Nominatim y OSRM configurables desde los ajustes.

---

## Requisitos

- WordPress 6.0 o superior.
- PHP 7.4 o superior.
- Permiso de administrador para configurar el plugin.
- Opcional: una API Key de Google Maps si se elige ese proveedor.
- Tema recomendado: **Astra** (el plugin funciona con otros temas, pero se integra mejor con los colores y estilos de Astra).

---

## Demo

Podés probar el plugin en: **[viajes.quierohacertuweb.com](https://viajes.quierohacertuweb.com)**

---

## Próximas mejoras

- **Notificaciones:** más eventos y plantillas de email personalizables.
- **Mercado Pago Argentina:** cobro a empresas y seguimiento de pagos.

---

## Licencia

GPLv2 o superior.
