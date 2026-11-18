-- Decisión confirmada por el usuario el 17/11/2026:
-- la tarifa del beneficiario es el TOTAL con IVA incluido.
-- Los recibos históricos conservan importes y snapshot originales.
UPDATE ps_config SET tarifa_modo='total',version=version+1
WHERE id=1 AND tarifa_modo<>'total';
