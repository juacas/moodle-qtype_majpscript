# Multianswer JP Script (`qtype_majpscript`)

**Idiomas:** [English](README.md) · Español

**Repositorio:** [moodle-qtype_majpscript](https://github.com/juacas/moodle-qtype_majpscript) ·
**Incidencias:** [MAJPScript issues](https://github.com/juacas/moodle-qtype_majpscript/issues)

MAJPScript utiliza **JPScript — JavaScript for Problem Scripting**, un lenguaje de scripting similar a JavaScript, interpretado de forma segura en PHP para generar preguntas paramétricas de Moodle.

Tipo de pregunta Moodle que amplía las preguntas de respuestas incrustadas (Cloze) con un contexto JPScript compartido, valores propios de cada intento y gráficos. Numerical JPScript proporciona el runtime JPScript completo, el modelo de contexto, los editores, los renderizadores, los recursos y los servicios de ejecución. MAJPScript depende de Numerical JPScript y conserva únicamente la integración Cloze y las adaptaciones de Tiny Cloze.

## Objetivos

- Generar valores a partir del contexto JPScript seleccionado al comenzar un intento.
- Sustituir marcadores como `[nombre]` en el enunciado y en las respuestas.
- Reutilizar el análisis, las subpreguntas, el renderizado y la calificación de `qtype_multianswer`.
- Guardar los resultados del contexto en el estado del intento para que la visualización y la calificación sean coherentes.

## Funciones principales

- Ejecuta el contexto seleccionado para cada intento.
- Sustituye marcadores `[variable]` en los fragmentos del texto Cloze.
- Guarda las variables y los datos necesarios para los gráficos en el paso del intento; la revisión ordinaria utiliza los valores guardados.
- Conserva el comportamiento de las subpreguntas y los comportamientos de pregunta de `qtype_multianswer`.

## Requisitos

- Moodle 4.5 o posterior, según el requisito de Numerical JPScript.
- Una versión de PHP admitida por Moodle y Numerical JPScript; el snapshot compartido utiliza propiedades `readonly` de PHP 8.1.
- `qtype_multianswer` activado y Numerical JPScript versión `2026102700` o posterior instalado.

## Instalación

1. Coloca el plugin en `question/type/majpscript`.
2. En Moodle, abre **Administración del sitio → Notificaciones** para instalarlo o actualizarlo.
3. Purga las cachés desde **Administración del sitio → Desarrollo → Purgar cachés**.

## Crear una pregunta

El formulario de edición incluye el selector compartido de **Contexto JPScript**. Crea un contexto en el gestor de Numerical JPScript, edita el script y los plots en el IDE y selecciónalo en la pregunta majpscript. Varias preguntas pueden compartir el mismo UUID de contexto. Cada pregunta mantiene su propio enunciado y sus campos Cloze; el contexto aporta las variables y los gráficos.

Usa `[nombre]` para insertar una variable de salida. Por ejemplo:

```text
El rectángulo tiene base [base] y altura [altura]. {1:NUMERICAL:=[area]:[tolerancia]#Calcula el área.}
```

Calcula `area` y `tolerancia` en JPScript y publícalas como variables de salida. La sintaxis Cloze `{1:...}` sigue correspondiendo a Moodle.

Los plots emplean el contexto, el IDE, la sustitución PHP y los renderizadores JavaScript de Numerical JPScript. Defínelos en la sección `plots` del contexto e inserta `[plot-identificador]` en el enunciado; `[plot-url-plot-2]` muestra el plot llamado `url-plot-2`. Los registros de los plots y las variables de salida se guardan con el intento, también para las subpreguntas numéricas incrustadas. Las previsualizaciones antiguas que no guardaron los registros de plots deben reiniciarse.

## Arquitectura del contexto y snapshot del intento

El commit `e4792005e64fab5d8d73055a53c1604128c96b2c` de Numerical JPScript incorporó `qtype_numericaljps\local\attempt_render_snapshot` y amplió `jps_context_service`. El snapshot reúne las variables de salida, los registros de plots, la versión y el identificador local del contexto, además de las definiciones de funciones MathPlot y las variables escalares que necesitan. El propio snapshot define los seis campos que se guardan en el paso de intento de Moodle; el servicio expone sus nombres a los consumidores.

majpscript utiliza el servicio en cada punto de integración:

| Fase | Llamada de majpscript | Resultado |
| --- | --- | --- |
| Edición | `add_question_context_selector()` | Añade el selector compartido al formulario. |
| Guardado e importación | `map_question()`, `unmap_question()`, `from_json()`, `get_or_store()` | Mantiene la asociación con el contexto e importa usando el modelo común. |
| Inicio del intento | `run_for_attempt()`, `snapshot_from_context()`, `write_attempt_snapshot()` | Ejecuta JPScript y guarda el snapshot completo en el intento de la pregunta principal. |
| Enunciado Cloze | `render_snapshot_text()`, `render_snapshot_question()` | Sustituye variables y plots en fragmentos, campos de la pregunta y subpreguntas que no son numericaljps. |
| Restauración y revisión | `snapshot_from_attempt()` | Recupera los valores y plots guardados. En intentos antiguos puede reconstruir metadatos de funciones que faltan. |
| Nueva versión de la pregunta | `merge_attempt_state()`, `merge_subquestion_attempt_state()` | Mantiene un único snapshot completo en la raíz y solo añade prefijo al estado propio de cada respuesta incrustada. |
| Respuesta incrustada | `attempt_state_fields()`, `is_attempt_state_field()` | El adaptador expone los campos JPScript de la pregunta principal sin duplicarlos con prefijos de subpregunta. |

El servicio separa a majpscript de los detalles de almacenamiento y renderizado del contexto, pero **majpscript sigue dependiendo del plugin Numerical JPScript** y de su tipo de subpregunta numérica. El análisis Cloze, la calificación y el comportamiento de `qtype_multianswer` siguen en majpscript. La [guía de arquitectura de Numerical JPScript](https://github.com/juacas/moodle-qtype_numericaljps/blob/main/docs/attempt-snapshot-architecture.md) detalla el antes y el después, los seis campos guardados, el ciclo del intento, la compatibilidad con intentos antiguos y los acoplamientos pendientes.

## Tipos de respuesta Cloze

Las subpreguntas estándar emplean el analizador y los renderizadores de `multianswer`:

| Tipos | Presentación |
| --- | --- |
| `MULTICHOICE`, `MULTICHOICE_S` (`MC`, `MCS`) | Desplegable con una respuesta. |
| `MULTICHOICE_V`, `MULTICHOICE_VS` (`MCV`, `MCVS`) | Botones de opción verticales. |
| `MULTICHOICE_H`, `MULTICHOICE_HS` (`MCH`, `MCHS`) | Botones de opción horizontales. |
| `MULTIRESPONSE`, `MULTIRESPONSE_S` (`MR`, `MRS`) | Casillas de selección verticales. |
| `MULTIRESPONSE_H`, `MULTIRESPONSE_HS` (`MRH`, `MRHS`) | Casillas de selección horizontales. |
| `SHORTANSWER`, `SHORTANSWER_C` (`SA`/`MW`, `SAC`/`MWC`) | Texto, opcionalmente sensible a mayúsculas. |
| `NUMERICAL`, `NM` | Respuesta numérica JPScript con soporte de marcadores. |

El sufijo `S` activa la mezcla de opciones. Se mantienen los pesos, fracciones, comentarios y escapes de Cloze:

```text
{2:MULTICHOICE_S:=[correcta]#Correcto~[incorrecta]#Inténtalo de nuevo}
{1:MULTIRESPONSE_HS:=[primera]~=[segunda]~[incorrecta]}
{3:NM:=[resultado]:[tolerancia]}
```

Se admiten encabezados sin peso (`{SHORTANSWER:=respuesta}`), el peso adicional antiguo (`{posición:TIPO:peso:=respuesta}`) y alias largos anteriores como `MULTIRESPONSE_SHUFFLED`. El guardado y la validación usan el mismo analizador. Al cargar una pregunta, las subpreguntas de elección recuperan del código Cloze su presentación y la opción de mezcla. Esto también corrige preguntas guardadas antes de analizar correctamente `_S`, sin necesidad de guardarlas otra vez.

Para ejecutar las pruebas de análisis, renderizado y calificación desde la raíz de Moodle:

```bash
vendor/bin/phpunit -c public/question/type/majpscript/phpunit.xml
```

## Integración con TinyMCE Cloze

Cuando el plugin `tiny_cloze` está instalado y activado, el formulario majpscript hace que la dependencia `tiny_cloze/commands` de `tiny_cloze/plugin` apunte a `qtype_majpscript/tiny_cloze_commands`. El formulario registra el módulo AMD `qtype_majpscript/tiny_cloze_bootstrap` con `js_call_amd()` antes de inicializar el editor. Moodle sigue cargando y configurando el plugin Tiny original, incluidos permisos, barra, traducciones, iconos y estilos. No se instala otro plugin Tiny. Si Tiny Cloze no está disponible o está desactivado, no se añade ese mapeo.

Los comandos adaptados admiten `body#page-question-type-majpscript` y mantienen el botón limitado al editor del enunciado. El diálogo acepta respuestas numéricas y tolerancias con un único marcador como `[resultado]`, `[tolerancia_1]`, `[param.m]` o `[param.tolerancias.0]`. Los atributos de objetos y los índices de arrays se separan con puntos. Cada segmento de la ruta admite letras ASCII, dígitos y guiones bajos, de acuerdo con `qtype_numericaljps_answer_processor`. Siguen vigentes la validación de números literales, las calificaciones, la retroalimentación y los escapes. Por ejemplo:

```text
{1:NUMERICAL:=[resultado]:[tolerancia]#Se esperaba [resultado]}
{1:NUMERICAL:=[param.m]:[param.tolerancias.0]#Se esperaba [param.m]}
```

En Tiny Cloze 1.15 el detector de `cloze.js` ya admite corchetes; el rechazo se producía en la validación numérica del diálogo. Se reutiliza el analizador original, incluidos sus grupos de captura y los caracteres Cloze escapados. Los marcadores de respuesta corta y opción múltiple no requieren modificar el analizador. El adaptador no evalúa expresiones como `[a]+[b]` como valores numéricos.

### Alternativas consideradas

- Modificar `tiny_cloze` directamente haría perder los cambios en una actualización.
- Cambiar el ID del `body` o registrar los botones después de inicializar TinyMCE alteraría la identidad de la página o llegaría tarde a su ciclo de inicialización.
- Redirigir el módulo completo de `tiny_cloze` duplicaría todos sus módulos y evitaría las rutas AMD y la caché de Moodle. Un intento anterior con `js_init_code()` se ejecutaba en la cola YUI, demasiado tarde para interceptar de forma fiable las dependencias AMD.
- Un mapa de dependencias limitado a la página conserva el ciclo del plugin original y reduce las copias mantenidas a los comandos y el diálogo. El validador numérico del diálogo es privado y no ofrece una API pública para ampliarlo.

### Desarrollo

`amd/src/tiny_cloze_commands.js` y `amd/src/tiny_cloze_ui.js` se adaptaron de Tiny Cloze **1.15 / 2026031700**. Al actualizar ese plugin, compara esos archivos con el código original y repite las comprobaciones en el navegador. Todo el IDE JPScript, los plots, la gestión de contextos, Monaco, MathJax y los recursos de visualización se cargan desde la dependencia Numerical JPScript; MAJPScript no incluye ni compila esos recursos compartidos.

Desde la raíz de Moodle, compila con las herramientas estándar:

```bash
npx grunt amd --files=public/question/type/majpscript/amd/src/tiny_cloze_commands.js,public/question/type/majpscript/amd/src/tiny_cloze_ui.js
php admin/cli/purge_caches.php
```

Distribuye tanto el código AMD como los archivos generados de `amd/build`. Purga las cachés de Moodle tras desplegarlo para evitar que un bundle RequireJS combinado y antiguo oculte los módulos nuevos.

Los escenarios de regresión están en `tests/behat/tiny_cloze.feature` y necesitan el plugin opcional `tiny_cloze` en la instalación de Behat. Cubren la inserción, la reapertura y el rechazo de marcadores o tolerancias incorrectos antes de guardar la pregunta. Los demás tipos de pregunta siguen utilizando los módulos originales de Tiny Cloze.
