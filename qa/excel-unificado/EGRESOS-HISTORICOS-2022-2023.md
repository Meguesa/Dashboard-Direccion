# Egresos históricos 2022/2023 — candidato QA
- Formatos constatados en originales: 2022 autofiltros con SUM final, 2023 autofiltros enero–abril y tablas mayo–diciembre.
- Resolver hojas mensuales específicas, excluir meses de otros años y áreas auxiliares, exigir 12 meses. La fecha de movimiento puede corresponder a un arrastre anterior.
- Autofiltro: excluir SUM de control; conciliar los tres campos con fórmula SUM del rango exacto y tolerancia máxima medio centavo. Tabla: utilizar el rango completo, no subtotal filtrado.
- No inferir empresa, banco ni tipo de pago de NEGOCIO; conservar como campo independiente. Claves históricas incluyen ejercicio.
- No modificar los originales ni reglas de 2024 en adelante. No instalar sobre QA-3 hasta verificar pruebas y plan de actualización con respaldo. No crear cron.
