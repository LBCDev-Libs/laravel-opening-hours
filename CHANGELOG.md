# Registro de cambios

Este proyecto sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).

## [0.1.0] - Sin publicar

### Añadido

- Horarios semanales y excepciones por fecha en relaciones polimórficas de Eloquent.
- Evaluación con zona horaria, política sin horario, resumen, rango y copia de días.
- Validación del formato de schedule-core y traducciones en español e inglés.
- Migración, configuración, factories y pruebas con Testbench para Laravel 12 y 13.

### Cambiado

- Se deja de dar soporte a Laravel 11: Composer bloquea todas sus versiones por avisos de seguridad, así que no se puede instalar en CI.
