# Checklist de entrega — 16 de noviembre de 2026

## Ajuste de prioridades — 17 de noviembre de 2026

- Confirmados: requisitos actuales de aprobación; varios estudiantes en un mismo específico; respeto a la visibilidad existente; antecedente opcional sin exigir firma/vigencia; vencimiento con aviso y cierre administrativo.
- Confirmado: el gestor autorizado responde y cierra las observaciones, como ya funciona actualmente.
- Definido para implementar: preaviso en cantidad de días antes del vencimiento y aviso dentro de la aplicación; no se exige correo. La fecha notice_at actual no satisface por sí sola esta forma de carga.
- Pendiente de definición por indicación del equipo: bajas/auditoría. CSV no fue resuelto en las respuestas recibidas.
- Mínimo offline según interpretación del equipo: acceso a la página previamente cargada y aviso de falta de conexión. Verificar ese recorrido antes de la exposición. El primer acceso a un sitio nunca cargado no puede funcionar sin conexión; esto no implica precargar todas las fichas.
- Priorizar un recorrido breve con datos ficticios. Las pruebas y funciones adicionales siguen siendo evidencia de respaldo, sin necesidad de mostrarlas todas en ocho minutos.

### Guion propuesto para ocho minutos

| Tiempo | Acción | Preparación |
| --- | --- | --- |
| 0:00–0:40 | Explicar objetivo, SQLite, web y API | Una frase sobre usuarios y convenios |
| 0:40–2:00 | Crear un borrador desde la web | Código único y texto breve preparados |
| 2:00–4:00 | Abrir un convenio ficticio ya preparado; mostrar partes y avanzar revisión/aprobación/firma | Dos instituciones, ninguna observación pendiente; aclarar que es otro registro preparado |
| 4:00–5:00 | Mostrar dos estudiantes en el mismo específico y un PDF | Datos y archivo ficticios previamente cargados |
| 5:00–5:45 | Consultar el listado desde la API | Petición autenticada preparada; no proyectar ni copiar el token en la entrega |
| 5:45–6:30 | Desconectar, recargar una ficha previamente consultada y mostrar el aviso; reconectar | Mismo navegador, origen y sesión; frontend compilado |
| 6:30–8:00 | Reserva para preguntas | No llenar este espacio con nuevas funciones |

El guion está preparado; falta ensayarlo con cronómetro. El recorrido de estados cuenta con prueba integral; no se afirma que esta exposición completa ya haya sido ensayada.

Estados: pendiente, implementado, verificado, fuera de alcance. Una prueba automatizada valida su caso concreto; no sustituye la aceptación docente ni una instalación en otra máquina.

| Prioridad | Caso / resultado esperado | Estado | Evidencia o pendiente |
| --- | --- | --- | --- |
| Alta | Crear borrador y rechazar código repetido | Verificado en API | AgreementMutationTest |
| Alta | Cargar partes y firmantes sin duplicar al reintentar | Verificado en API | AgreementMutationTest: reintento conserva una sola parte y un solo firmante |
| Alta | Rechazar firmante de una parte perteneciente a otro convenio | Verificado en API | Rechazo sin crear persona ni incrementar versión del otro convenio |
| Alta | Pasar de borrador a revisión, aprobado y firmado desde React | Verificado con API y SQLite reales | BrowserIntegration/workflow.spec.js: recorrido hasta firma, finalización y archivo |
| Alta | Rechazar aprobación sin dos instituciones y con observaciones pendientes | Verificado en API | Regla existente; rechazo por falta de partes incluido en prueba real |
| Alta | Vincular antecedente sin modificarlo; rechazar duplicados/ciclos | Verificado en API | Prueba real aprobada: el antecedente conserva estado y versión |
| Alta | Personas repetidas con participaciones independientes | Verificado en API | Identidad propia de participación y recibos de reintento |
| Alta | PDFs privados, revisión administrativa y eliminación de rechazados | Verificado en API | DocumentWorkflowTest; prueba de interfaz simulada |
| Alta | Offline, recarga, reconexión, sesión vencida, separación por cuenta | Verificado con API simulada | tests/Browser/convenios.spec.js |
| Alta | Conflicto no sobrescribe datos y administración resuelve | Verificado en API | Propuestas persistidas y resolución versionada |
| Alta | Instalación desde cero en otra máquina usando README | Pendiente manual | Anotar equipo, versiones, fecha y resultado |
| Alta | Demostración con distintos roles y unidades | Pendiente manual | Revisor del seeder pertenece a Rectorado, no a Ingeniería |
| Alta | Finalización y abandono, motivo y fecha efectiva | Verificado en API | Finalización y archivo verificados con React/API/SQLite reales; abandono y fechas en API. Solo administración; SQLite rechaza cierre sin fecha |
| Media | Fechas inclusivas y alertas basadas en preaviso contractual | Parcial | Vencimiento inclusivo en Argentina y aviso de cierre pendiente verificados; faltan alertas contractuales |
| Media | CSV y permisos de exportación | Implementado | Exporta los resultados filtrados dentro del alcance del usuario. |
| Media | Baja lógica, consulta de descartados y auditoría desde la web | Pendiente | No hay circuito completo |
| Alta | Invariantes de aprobación directamente en SQLite | Pendiente | Actualmente se validan en la aplicación |
| Alta | Requisitos de aprobación confirmados por el profesor | Confirmado | Dos instituciones distintas, incluida UNLPam, y ninguna observación pendiente; no agregar requisitos de documentos o firmantes no solicitados |
| Alta | Diccionario de datos, API y diagrama acordes al código final | Pendiente de revisión | Incluir los nuevos endpoints en documentación de API |
| Baja | Aplicación móvil, múltiples antecedentes, asociaciones generales, comparación visual de PDFs | Fuera de alcance | Simplificación aprobada |

## Registro de prueba manual

Copiar una fila por caso: `Caso | Rol/unidad | Pasos | Resultado esperado | Resultado obtenido | Evidencia | Fecha | Responsable`.

Usar exclusivamente personas, instituciones y PDFs ficticios. Para marcar un caso como verificado, anotar evidencia concreta y repetir también su alternativa rechazada (sin permisos, versión vieja o dato faltante).

## Orden de cierre

1. Completado: 68 pruebas de API (336 aserciones), 5 de navegador con respuestas simuladas y 1 circuito integral con React, API y SQLite real; compilación correcta. Evidencia visual: storage/app/frontend-real-workflow.png.
2. Hacer la demostración manual de roles y la instalación en otra máquina.
3. Completar alertas contractuales y los requisitos restantes que entren en la entrega acordada.
4. Actualizar diccionario, diagrama y API; anotar explícitamente pendientes y exclusiones.
