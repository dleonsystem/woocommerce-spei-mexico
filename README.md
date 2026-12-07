# Lion Systems Bank Transfers for SPEI (gratis)

> Antes «SPEI México para WooCommerce» (y la Pro, «SPEI México Pro»). Desde la 0.2.0 el slug y el *text domain* son `lion-systems-bank-transfers-for-spei` (cambio pedido por la revisión de wordpress.org). Plugin independiente: no está afiliado a Banco de México ni a WooCommerce.

Cobra por **transferencia SPEI a tu CLABE** en tu tienda WooCommerce, sin comisiones de pasarela.
Plugin de WordPress gratuito y de código abierto (GPLv2 o posterior), hecho en México por [Lion Systems](https://www.lionsystems.com.mx/plugins/spei-woocommerce?utm_source=github&utm_medium=readme&utm_campaign=spei-gratis).

![Datos de pago SPEI en la página de pedido recibido](.wordpress-org/screenshot-1.png)

## Por qué

WooCommerce trae «Transferencia bancaria directa», pero está pensada para IBAN y SWIFT. En México se paga por SPEI a una CLABE de 18 dígitos. Este plugin agrega un método de pago hecho para ese flujo.

## Qué hace

**Para tus clientes**
- Datos de pago claros en la página de «Pedido recibido» y en el correo: banco, beneficiario, CLABE, monto exacto y concepto.
- Botón «Copiar» junto a cada dato, para pegarlo en la app del banco sin errores.
- Concepto y referencia numérica basados en el número de pedido.
- Formulario «Ya pagué» donde el cliente captura su clave de rastreo SPEI.

**Para tu tienda**
- Valida el dígito verificador de tu CLABE al guardarla.
- Pedidos «En espera» con inventario apartado.
- Cancelación automática de pedidos no pagados a las horas que elijas (48 por omisión), liberando inventario.
- Si el cliente ya reportó su pago, el pedido no se cancela y te llega un correo.
- Caja en el pedido con lo necesario para verificar la transferencia en el CEP de Banxico.
- Checkout por bloques y clásico; compatible con HPOS.
- En inglés; las traducciones llegan desde translate.wordpress.org (los `.po` de español de México y España están en `translations/` para importarlos allí; no van en el ZIP).

## Instalación

1. Descarga el ZIP desde [Releases](../../releases) o desde [lionsystems.com.mx](https://www.lionsystems.com.mx/plugins/spei-woocommerce?utm_source=github&utm_medium=readme&utm_campaign=spei-gratis).
2. En WordPress: **Plugins → Añadir nuevo → Subir plugin** y actívalo.
3. **WooCommerce → Ajustes → Pagos → Transferencia SPEI**: captura banco, beneficiario y CLABE.

Requisitos: WordPress 6.5+, WooCommerce, PHP 7.4+ y moneda MXN.

## ¿Quieres que los pagos se confirmen solos? → Lion Systems SPEI Pro

La versión gratuita deja todo listo para que verifiques cada transferencia a mano en el CEP de Banxico.
**Lion Systems SPEI Pro** valida los pagos por lotes, sin revisar pedido por pedido:

1. El plugin arma el archivo con todos los pagos reportados (hasta 500).
2. Lo subes a la consulta de comprobantes por lotes del CEP de Banxico.
3. Subes al plugin el ZIP que te devuelve Banxico.
4. Los pedidos cuyo comprobante coincide (monto, CLABE, fecha y clave de rastreo) se marcan como pagados; los demás quedan en espera con una nota. Una misma transferencia no puede pagar dos pedidos.

El plugin no entra al portal de Banxico por ti: usa el servicio público tal como lo describe su guía de operación.

**$800.40 MXN al año (IVA incluido), licencia por tienda.** Factura disponible.
👉 [Ver Lion Systems SPEI Pro](https://www.lionsystems.com.mx/plugins/spei-woocommerce?utm_source=github&utm_medium=readme&utm_campaign=spei-pro)

¿Necesitas ayuda para instalarlo o adaptar tu tienda? Escríbenos a soporte@lionsystems.com.mx.

## Desarrollo

```bash
git config core.hooksPath .githooks   # una vez por clon: cada push corre el CI rápido
bin/ci.sh --rapido                    # sintaxis en PHP 7.4–8.4 y pruebas unitarias (≈ 20 s)
bin/ci.sh                             # CI completo, antes de publicar cualquier versión
bin/ci.sh --wc anterior               # lo mismo con la versión menor anterior de WooCommerce
bin/empaquetar.sh                     # genera lion-systems-bank-transfers-for-spei.zip (sin .po/.mo ni archivos de desarrollo)
```

### CI local

El CI corre en tu equipo con Docker (no usa GitHub Actions). Necesita Docker, bash (Git Bash sirve) y Python con Playwright (`pip install playwright && playwright install chromium`).

`bin/ci.sh` hace, en orden:

1. **Sintaxis** del código que se distribuye en PHP 7.4, 8.0, 8.1, 8.2, 8.3 y 8.4.
2. **Unitarias** sin WordPress (`tests/unitarias/`): CLABE, bancos y petición de reseña.
3. **Paquete** igual al que se sube a wordpress.org (respeta `.distignore`).
4. **Tienda temporal**: WordPress + WooCommerce reales en Docker, en pesos, con la CLABE de ejemplo, en http://localhost:8099.
5. **Plugin Check**, la revisión oficial de wordpress.org, sobre el paquete: los errores detienen el CI y los avisos se reportan.
6. **Integración** (`tests/integracion/pruebas.php`) con pedidos HPOS y CPT: ajustes y validación de la CLABE, pedido en espera con inventario apartado, cancelación automática, reporte de la clave de rastreo y sus rechazos, clave repetida y petición de reseña.
7. **Navegador** (`tests/e2e/compra.py`): compra como invitado en el checkout de bloques y en el clásico, aviso de pago del cliente, caja SPEI del pedido en el administrador y rechazo de una CLABE inválida en los ajustes.

Los registros y capturas de cada corrida quedan en `.dev/ci/<fecha-hora>/`. La tienda temporal se borra al terminar (`--mantener` la deja para revisarla).

Reportes de errores y propuestas: [Issues](../../issues).

---

# Lion Systems Bank Transfers for SPEI (free) — English

Accept **SPEI bank transfers to your Mexican CLABE** in WooCommerce with no gateway fees: clear payment instructions with copy buttons, CLABE validation, automatic cancellation of unpaid orders, and an "I already paid" form with the SPEI tracking key. Free and open source (GPLv2+).

Need batch payment validation against Banxico's CEP (you upload the batch file and Banxico's ZIP; matching orders are marked paid)? See [Lion Systems SPEI Pro](https://www.lionsystems.com.mx/plugins/spei-woocommerce?utm_source=github&utm_medium=readme&utm_campaign=spei-pro).
