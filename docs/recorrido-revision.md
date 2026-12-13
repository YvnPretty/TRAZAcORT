# Recorrido de revisión

1. Cliente: busca un proyecto, ordénalo por entrega y recarga. Verifica que los proyectos sin fecha queden al final y que otra cuenta no herede filtros.
2. Auditor: selecciona un rango rápido, cambia el responsable y aplica. Si cambias un filtro sin aplicar, las descargas no se habilitan hasta actualizar el resultado. Las descargas incluyen todos los eventos coincidentes, aunque la vista se divida en páginas.
3. Gestor: guarda dos versiones, intercámbialas y abre las partidas de ambos cortes. Copia el resumen y compáralo con el CSV. Las operaciones de facturación no cambian.

Pruebas de interfaz sin dependencias: desde el repositorio, ejecuta node --test frontend/tests/*.test.js.
