# lbcdev/laravel-opening-hours

🚧 **Pre-1.0** · PHP ^8.2 · Laravel 12 y 13 (13 requiere PHP ≥8.3) · MIT

Capa Eloquent de la suite de horarios de LBCDev. Persiste la semana, las excepciones y las temporadas de cualquier modelo. El núcleo PHP `lbcdev/schedule-core` valida las franjas, evalúa los instantes con Spatie y ofrece un generador de huecos.

Turnómetro migrará su tabla `horarios_oficina` a estas relaciones. La migración del paquete crea las tablas nuevas y deja intactos los datos existentes. Para sustituir `estaAbierta`, `tieneHorario`, `rangoHoras` y `resumenHorario` usa respectivamente `isOpenNow()`, `hasOpeningHours()`, `openingHoursRange()` y `openingHoursSummary()`.

## Instalación

Ejecuta en tu aplicación:

```bash
composer require lbcdev/laravel-opening-hours
php artisan migrate
```

Laravel descubre el proveedor y carga la migración automáticamente.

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

Las tres tablas usan `morphs('schedulable')`. Comprueba que el tipo de clave configurado en Laravel coincide con el de los propietarios. Cada franja ocupa una fila en `opening_hours`. Los enteros pequeños `opens_minute` y `closes_minute` representan minutos desde medianoche y permiten guardar 24:00 como 1440 en SQLite, MySQL y PostgreSQL. Un día completo ocupa una fila de 0 a 1440 con `is_all_day` activo para conservar la diferencia con una franja personalizada idéntica. Un día cerrado no tiene filas.

## Migración desde 0.1

Actualiza el paquete a 0.2 con `lbcdev/schedule-core ^0.2`. Conserva la migración original aplicada. Con carga automática ejecuta `php artisan migrate`. Si gestionas las migraciones en la aplicación, publica la nueva sin sobrescribir las existentes.

```bash
php artisan vendor:publish --tag=opening-hours-migrations
php artisan migrate
```

`2026_12_20_000000_add_ranges_and_periods.php` conserva las filas anteriores con `end_date = null` y crea `opening_hour_periods`. Si publicaste la configuración, puedes añadir `table_names.opening_hour_periods` y `models.opening_hour_period` para personalizarlos. Revisa las traducciones publicadas, especialmente `range_order`.

Antes de revertir, guarda las temporadas y los finales de rango porque 0.1 no los representa. Resuelve primero los inicios repetidos por propietario. El índice antiguo impide revertir mientras existan.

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

Guarda primero el propietario. `setWeeklySchedule()` sustituye la semana en una transacción y conserva las excepciones. Las fechas locales usan `Y-m-d`. Repetir el mismo inicio y fin actualiza la fila de `opening_hour_exceptions`. Sin sobrescribir el método del ejemplo se usa `opening-hours.timezone` o, si es `null`, `app.timezone`.

El resumen usa el idioma de Laravel por defecto. El rango redondea hacia fuera en horas enteras y devuelve `null` si la semana está vacía. Ambos describen la semana habitual.

### Franjas nocturnas

```php
$oficina->setWeeklySchedule(new WeeklySchedule([5 => DaySchedule::custom(['22:00-02:00'])]));
$oficina->openingHoursSummary('es'); // V 22:00–02:00
$oficina->openingHoursRange(); // [22, 26]
```

`TimeRange` guarda la noche del viernes en una sola fila de 1320 a 1560 minutos. El cierre suma 1440 y `weeklySchedule()` reconstruye la franja con esos minutos. Cerrar el sábado conserva la apertura del viernes hasta las 02:00. Cerrar el viernes la elimina.

### Excepciones de rango

```php
$oficina->addOpeningException(new ScheduleException(
    '2027-12-24', DaySchedule::closed(), 'Navidad', endDate: '2027-12-31',
));
$oficina->addOpeningException(new ScheduleException('2027-12-28', DaySchedule::allDay(), 'Guardia'));
$oficina->resolveDate('2027-12-28'); // source = exception, name = Guardia, schedule = DaySchedule
$oficina->hoursForDate('2027-12-31')->isClosed(); // true
$oficina->removeOpeningException('2027-12-24', '2027-12-31');
```

Los extremos se incluyen y el máximo es de 366 días. Para borrar solo el día suelto omite el segundo argumento. El índice único incluye ambas fechas. MySQL y SQLite permiten repetir valores nulos en ese índice, por lo que el trait valida el conjunto con `Schedule` dentro de la transacción.

### Temporadas y precedencia

```php
use LBCDev\ScheduleCore\ValueObjects\Period;

$verano = new WeeklySchedule(array_fill(1, 5, DaySchedule::custom(['08:00-15:00'])));
$oficina->setOpeningPeriods([Period::yearly('Verano', '06-15', '09-15', $verano)]);
$oficina->openingPeriodsSummary('es'); // ['Verano 15/06–15/09: L–V 08:00–15:00']
$oficina->addOpeningPeriod(Period::between('Feria', '2027-07-01', '2027-07-07', $oficina->weeklySchedule()));
$oficina->resolveDate('2027-07-02')['name']; // Feria
$oficina->removeOpeningPeriod('Feria');
```

`openingPeriods()` devuelve los objetos `Period`. `setOpeningPeriods()` sustituye todas las temporadas en una transacción. Al borrar, un entero identifica una fila y una cadena elimina todas las temporadas con ese nombre. Los periodos anuales admiten el cambio de año.

El núcleo elige el día completo por este orden. Primero la excepción de día, después el rango más corto, la temporada concreta, la anual y finalmente la semana base. Se rechazan los solapes entre temporadas del mismo tipo y entre excepciones de igual duración. `resolveDate()` indica el origen (`exception`, `period` o `weekly`), el motivo o nombre y el horario. `hoursForDate()` devuelve solo el día propietario. Usa `isOpenAt()` para incluir la franja de la víspera.

### Sin horario

Con cero filas semanales, `hasOpeningHours()` devuelve `false`. `isOpenNow()` e `isOpenAt()` aplican `when_no_schedule = open` solo cuando `Schedule::hasSchedule()` es falso y la fecha no tiene una regla explícita. Cualquier apertura semanal, excepcional o de temporada desactiva esa política incluso fuera de sus fechas. Cambia el valor a `closed` para cerrar. Para vaciar la semana usa `setWeeklySchedule(new WeeklySchedule)`.

`schedule()` entrega el objeto del núcleo para consultar transiciones o pasarlo a `SlotGenerator`. El núcleo considera cerrados los días vacíos y su `hasSchedule()` también cuenta aperturas excepcionales. La política anterior se aplica en los métodos del modelo.

### Formato y validación

Los días son ISO del 1 (lunes) al 7 (domingo). Se omiten los cerrados o se indican expresamente. La apertura se incluye y el cierre se excluye. Una franja nocturna se incluye en el día en que comienza.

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

### Reglas para listas de formulario

```php
use LBCDev\OpeningHours\Rules\ValidOpeningExceptions;
use LBCDev\OpeningHours\Rules\ValidOpeningPeriods;

$request->validate([
    'periods' => ['present', 'array', new ValidOpeningPeriods],
    'exceptions' => ['present', 'array', new ValidOpeningExceptions],
]);
```

Cada regla valida la lista completa con `Schedule` y traduce `InvalidScheduleException::getErrorCode()`. Usa los formatos de `Period::fromArray()` y `ScheduleException::fromArray()`.

```json
{
  "periods": [{"name":"Verano","type":"yearly","start":"06-15","end":"09-15","weekly":{"5":{"type":"custom","ranges":[["22:00","02:00"]]}}}],
  "exceptions": [{"date":"2027-12-24","end_date":"2027-12-31","type":"closed","reason":"Navidad"}]
}
```

### Relaciones y borrado

Puedes precargar `openingHours`, `openingHourExceptions` y `openingHourPeriods` con `with()`. La semana y el horario se memorizan por instancia. El trait invalida la caché al guardar el propietario o modificar el horario mediante su API. Tras escrituras directas o desde otra instancia, llama a `forgetOpeningHours()` o consulta con `fresh()`.

El evento `deleted` elimina las franjas, excepciones y temporadas al borrar definitivamente el propietario. Con `SoftDeletes` se conservan hasta `forceDelete()`. El borrado masivo por consulta, SQL directo y el borrado sin eventos requieren limpieza manual.

## Desarrollo

Ejecuta `composer install`, `vendor/bin/phpunit` y `vendor/bin/pint --test`. Las pruebas usan Testbench y SQLite en memoria. Composer admite PHPUnit 12 y PHPUnit 11.5 para combinaciones que lo necesiten, incluido PHP 8.2.
