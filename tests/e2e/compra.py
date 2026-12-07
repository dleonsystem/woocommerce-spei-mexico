# Prueba de punta a punta en un navegador real (Playwright, Chromium sin ventana).
# La corre bin/ci.sh contra la tienda temporal; no se distribuye con el plugin.
# Variables: BASE, WP_ADMIN, WP_PASS, PRODUCTO, CHECKOUT (bloques|clasico), PEDIDOS (hpos|cpt),
#            SALIDA (carpeta para capturas si algo falla), AJUSTES=1 para probar también la CLABE inválida.
import os, random, re, sys, time
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

BASE = os.environ['BASE'].rstrip('/')
MODO = os.environ.get('CHECKOUT', 'bloques')
SALIDA = Path(os.environ.get('SALIDA', '.')); SALIDA.mkdir(parents=True, exist_ok=True)
fallas = 0


def ver(nombre, ok):
    global fallas
    print(('OK    ' if ok else 'FALLA ') + nombre, flush=True)
    if not ok:
        fallas += 1


def captura(page, nombre):
    try:
        page.screenshot(path=str(SALIDA / f'{MODO}-{nombre}.png'), full_page=True)
    except Exception:
        pass


def entrar_admin(nav):
    ctx = nav.new_context(viewport={'width': 1280, 'height': 900})
    pg = ctx.new_page(); pg.set_default_timeout(60000)
    pg.goto(BASE + '/wp-login.php')
    pg.fill('#user_login', os.environ['WP_ADMIN']); pg.fill('#user_pass', os.environ['WP_PASS'])
    pg.click('#wp-submit'); pg.wait_for_url('**/wp-admin/**')
    return ctx, pg


def llenar_bloques(page):
    page.wait_for_selector('.wc-block-checkout', timeout=60000)
    page.fill('#email', 'ana@example.test')
    pre = 'billing' if page.locator('#billing-first_name').count() else 'shipping'
    for campo, valor in [('first_name', 'Ana'), ('last_name', 'López'), ('address_1', 'Av. Reforma 100'),
                         ('city', 'Ciudad de México'), ('postcode', '06600'), ('phone', '5512345678')]:
        loc = page.locator(f'#{pre}-{campo}')
        if loc.count():
            loc.fill(valor)
    estado = page.locator(f'#{pre}-state')
    if estado.count():
        if estado.evaluate('e => e.tagName') == 'SELECT':
            opciones = estado.locator('option').all_text_contents()
            elegida = next((o for o in opciones if re.search(r'Ciudad de M|Mexico City|Distrito', o)), opciones[1])
            estado.select_option(label=elegida)
        else:
            estado.fill('Ciudad de México'); page.keyboard.press('Enter')
    radio = page.locator('#radio-control-wc-payment-method-options-spei_mx')
    if radio.count() and radio.is_visible():
        radio.check()
    time.sleep(1)
    page.wait_for_function("() => !document.querySelector('.wc-block-components-checkout-place-order-button[disabled]')", timeout=60000)
    page.click('.wc-block-components-checkout-place-order-button')


def llenar_clasico(page):
    page.wait_for_selector('form.checkout', timeout=60000)
    for sel, val in [('#billing_first_name', 'Ana'), ('#billing_last_name', 'López'), ('#billing_address_1', 'Av. Reforma 100'),
                     ('#billing_city', 'Ciudad de México'), ('#billing_postcode', '06600'), ('#billing_phone', '5512345678'),
                     ('#billing_email', 'ana@example.test')]:
        if page.locator(sel).count():
            page.fill(sel, val)
    page.evaluate("""() => { const s = document.querySelector('#billing_state'); if (s && s.tagName === 'SELECT') {
        const o = [...s.options].find(o => /Ciudad de M|Mexico City|Distrito/.test(o.text)) || s.options[1]; s.value = o.value;
        if (window.jQuery) { jQuery(s).trigger('change'); } else { s.dispatchEvent(new Event('change', {bubbles: true})); } } }""")
    page.wait_for_load_state('networkidle')
    page.wait_for_function("() => !document.querySelector('.blockUI.blockOverlay')", timeout=60000)
    radio = page.locator('#payment_method_spei_mx')
    if radio.count() and radio.is_visible():
        radio.check()
    page.click('#place_order')


with sync_playwright() as p:
    nav = p.chromium.launch()

    # 1. Ajustes: una CLABE con dígito de control erróneo no se guarda.
    if os.environ.get('AJUSTES') == '1':
        ctx, pg = entrar_admin(nav)
        pg.goto(BASE + '/wp-admin/admin.php?page=wc-settings&tab=checkout&section=spei_mx')
        antes = pg.input_value('#woocommerce_spei_mx_clabe')
        pg.fill('#woocommerce_spei_mx_clabe', '032180000118359718')
        with pg.expect_navigation():
            pg.click('button[name="save"]')
        ver('ajustes: avisa que la CLABE no es válida', pg.get_by_text('The CLABE is not valid').count() > 0)
        ver('ajustes: conserva la CLABE anterior', pg.input_value('#woocommerce_spei_mx_clabe') == antes)
        if fallas: captura(pg, 'ajustes')
        ctx.close()

    # 2. Compra como invitado.
    ctx = nav.new_context(viewport={'width': 1280, 'height': 900})
    page = ctx.new_page(); page.set_default_timeout(60000)
    page.goto(BASE + f"/?add-to-cart={os.environ['PRODUCTO']}")
    page.goto(os.environ['CHECKOUT_URL'])
    try:
        llenar_bloques(page) if MODO == 'bloques' else llenar_clasico(page)
        page.wait_for_url('**order-received**', timeout=90000)
        page.wait_for_load_state('networkidle')
        ver(f'{MODO}: el pedido se crea y llega a «Pedido recibido»', True)
    except Exception as e:
        ver(f'{MODO}: el pedido se crea y llega a «Pedido recibido» ({type(e).__name__})', False)
        captura(page, 'checkout'); nav.close(); sys.exit(1)

    texto = page.inner_text('body')
    ver(f'{MODO}: muestra la CLABE formateada', '032 180 00011835971 9' in texto)
    ver(f'{MODO}: muestra el beneficiario', 'Tienda CI' in texto)
    ver(f'{MODO}: hay botones para copiar', page.locator('.tsmx-copiar').count() > 0)
    m = re.search(r'order-received/(\d+)', page.url) or re.search(r'order-received=(\d+)', page.url)
    pedido = m.group(1) if m else ''

    clave = 'MBAN01002612%06d' % random.randint(0, 999999)
    page.fill('#tsmx_rastreo', clave)
    page.select_option('#tsmx_banco', label='BBVA MEXICO')
    with page.expect_navigation(timeout=90000):
        page.locator('#tsmx_rastreo').evaluate('e => e.form.requestSubmit()')
    ver(f'{MODO}: confirma al cliente que recibió el aviso de pago', page.get_by_text('We received your payment notice').count() > 0)
    if fallas: captura(page, 'gracias')
    ctx.close()

    # 3. El pedido en el administrador muestra la clave para validarla en el CEP.
    ctx, pg = entrar_admin(nav)
    url = (f'/wp-admin/admin.php?page=wc-orders&action=edit&id={pedido}' if os.environ.get('PEDIDOS', 'hpos') == 'hpos'
           else f'/wp-admin/post.php?post={pedido}&action=edit')
    pg.goto(BASE + url)
    caja = pg.locator('#tsmx-pago')
    ver(f'{MODO}: la caja SPEI del pedido muestra la clave de rastreo', caja.count() > 0 and clave in caja.inner_text())
    ver(f'{MODO}: el pedido sigue «En espera»', pg.locator('#order_status').input_value() == 'wc-on-hold')
    if fallas: captura(pg, 'pedido')
    ctx.close(); nav.close()

print('TODO OK' if not fallas else f'FALLAS: {fallas}')
sys.exit(1 if fallas else 0)
