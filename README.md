# lbcdev/laravel-opening-hours

🚧 **Pre-1.0** · PHP ^8.2 · Laravel 11, 12 y 13 (13 requiere PHP ≥8.3) · MIT

Capa Eloquent de la suite de horarios de LBCDev. Persiste la semana y las excepciones de cualquier modelo. El núcleo PHP `lbcdev/schedule-core` valida las franjas, evalúa los instantes con Spatie y ofrece un generador de huecos.

Turnómetro migrará su tabla `horarios_oficina` a estas relaciones. La migración del paquete crea las tablas nuevas y deja intactos los datos existentes. Para sustituir `estaAbierta`, `tieneHorario`, `rangoHoras` y `resumenHorario` usa respectivamente `isOpenNow()`, `hasOpeningHours()`, `openingHoursRange()` y `openingHoursSummary()`.

## Instalación

Cuando el paquete esté publicado, ejecuta en tu aplicación:

```bash
composer require lbcdev/laravel-opening-hours
php artisan migrate
```

Laravel descubre el proveedor y carga la migración automáticamente. Si el núcleo aún no está en Packagist, registra también el repositorio VCS `https://github.com/LBCDev-Libs/schedule-core` en el Composer de la aplicación. Composer solo consulta los repositorios del proyecto raíz.

Para personalizar la instalación antes de migrar:

```bash
php artisan vendor:publish --tag=opening-hours-config
php artisan vendor:publish --tag=opening-hours-translations
```

En `config/opening-hours.php`, ajusta `table_names` y `models` si necesitas otras tablas o subclases de los modelos del paquete. Usa la misma conexión que el propietario. Si quieres gestionar la migración desde la aplicación, pon `load_migrations` en `false` y ejecuta:

```bash
php artisan vendor:publish --tag=opening-hours-migrations
php artisan migrate
```

Las dos tablas usan `morphs('schedulable')`. Comprueba que el tipo de clave configurado en Laravel coincide con el de los propietarios. Cada franja ocupa una fila en `opening_hours`. Los enteros pequeños `opens_minute` y `closes_minute` representan minutos desde medianoche y permiten guardar 24:00 como 1440 en SQLite, MySQL y PostgreSQL. Un día completo ocupa una fila de 0 a 1440 con `is_all_day` activo para conservar la diferencia con una franja personalizada idéntica. Un día cerrado no tiene filas.

## Uso

```php
use Illuminate\Database\Eloquent\Model;
use LBCDev\OpeningHours\Concerns\HasOpeningHours;
use LBCDev\OpeningHours\Contracts\HasOpeningHours as OpeningHoursContract;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class Oficina extends Model implements OpeningHoursContract
{
    use HasOpeningHours;

    public function openingHoursTimezone(): string
    {
        return 'Europe/Madrid';
    }
}

$oficina = Oficina::findOrFail(1);
$oficina->setWeeklySchedule(new WeeklySchedule([
    1 => DaySchedule::custom(['09:00-14:00', '16:00-18:00']),
    6 => DaySchedule::allDay(),
]));
$oficina->copyOpeningDay(1, [2, 3, 4, 5]);
$oficina->addOpeningException(new ScheduleException('2027-01-06', DaySchedule::closed(), 'Festivo'));
$oficina->addOpeningException(new ScheduleException('2027-01-10', DaySchedule::custom(['10:00-12:00'])));

$oficina->isOpenNow();
$oficina->isOpenAt(new DateTimeImmutable('2027-01-10 09:00 UTC')); // true
$oficina->openingHoursSummary('es'); // L–V 09:00–14:00, 16:00–18:00; S 24 h
$oficina->openingHoursRange(); // [0, 24]
$oficina->removeOpeningException('2027-01-10');
```

Guarda primero el propietario. `setWeeklySchedule()` sustituye la semana en una transacción y conserva las excepciones. Cada fecha local `Y-m-d` admite una excepción que reemplaza el día entero. Repetir la fecha actualiza la fila de `opening_hour_exceptions`. Sin sobrescribir el método del ejemplo se usa `opening-hours.timezone` o, si es `null`, `app.timezone`.

El resumen usa el idioma de Laravel por defecto. El rango redondea hacia fuera en horas enteras y devuelve `null` si la semana está vacía. Ambos describen la semana habitual.

### Sin horario

Con cero filas semanales, `hasOpeningHours()` devuelve `false`. En ese caso `isOpenNow()` e `isOpenAt()` permiten atender por defecto (`when_no_schedule = open`). Cambia el valor a `closed` para cerrar. Una excepción explícita tiene prioridad solo en su fecha. Para vaciar la semana usa `setWeeklySchedule(new WeeklySchedule)`.

`schedule()` entrega el objeto del núcleo para consultar transiciones o pasarlo a `SlotGenerator`. El núcleo considera cerrados los días vacíos y su `hasSchedule()` también cuenta aperturas excepcionales. La política anterior se aplica en los métodos del modelo.

### Formato y validación

Los días son ISO del 1 (lunes) al 7 (domingo). Se omiten los cerrados o se indican expresamente. La apertura se incluye y el cierre se excluye. Divide una franja nocturna en dos días por medianoche.

```json
{
  "1": {"type": "custom", "ranges": [["09:00", "14:00"], ["16:00", "18:00"]]},
  "6": {"type": "all_day", "ranges": []},
  "7": {"type": "closed", "ranges": []}
}
```

```php
use LBCDev\OpeningHours\Rules\ValidWeeklySchedule;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

$data = $request->validate(['week' => ['present', 'array', new ValidWeeklySchedule]]);
$oficina->setWeeklySchedule(WeeklySchedule::fromArray($data['week']));
$week = $oficina->weeklySchedule()->toArray(); // Los siete días
```

### Relaciones y borrado

Puedes precargar `openingHours` y `openingHourExceptions` con `with()`. La semana y el horario se memorizan por instancia. El trait invalida la caché al guardar el propietario o modificar el horario mediante su API. Tras escrituras directas o desde otra instancia, llama a `forgetOpeningHours()` o consulta con `fresh()`.

El evento `deleted` elimina las franjas y excepciones al borrar definitivamente el propietario. Con `SoftDeletes` se conservan hasta `forceDelete()`. El borrado masivo por consulta, SQL directo y el borrado sin eventos requieren limpieza manual.

## Desarrollo

Ejecuta `composer install`, `vendor/bin/phpunit` y `vendor/bin/pint --test`. Las pruebas usan Testbench y SQLite en memoria. Composer admite PHPUnit 12 y PHPUnit 11.5 para combinaciones que lo necesiten, incluido PHP 8.2.
