"""Capture the actual Rango PHP UI against a disposable CI-only database."""
import base64
import os
from pathlib import Path
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright

assert os.environ.get("GITHUB_ACTIONS") == "true"
assert os.environ.get("RANGO_DB_NAME") == "rango_gallery"
base = "http://127.0.0.1:8931"
out = Path("gallery-output")
out.mkdir(exist_ok=True)
with sync_playwright() as p:
    browser = p.chromium.launch()
    ctx = browser.new_context(viewport={"width": 1440, "height": 1000}, locale="pt-BR",
                              service_workers="block", reduced_motion="reduce")
    def route(r):
        u = urlsplit(r.request.url)
        if u.hostname == "127.0.0.1" or (r.request.method == "GET" and u.hostname in ("cdn.jsdelivr.net", "code.jquery.com", "cdnjs.cloudflare.com")):
            r.continue_()
        else:
            r.abort()
    ctx.route("**/*", route)
    page = ctx.new_page()
    def visit(path, marker):
        response = page.goto(base + path, wait_until="load")
        assert response and response.status == 200, path
        page.get_by_text(marker, exact=False).first.wait_for()
        assert "Fatal error" not in page.locator("body").inner_text()
    def shot(name):
        page.evaluate("document.fonts.ready")
        page.wait_for_timeout(350)
        assert page.locator("img").first.evaluate("(i) => i.complete && i.naturalWidth > 0")
        page.screenshot(path=str(out / (name+".jpg")), type="jpeg", quality=78, animations="disabled")
    visit("/index.php", "Burger Clássico")
    shot("cardapio")
    page.get_by_role("link",name="Escolher Burger Clássico").click()
    page.locator(".catalog-dialog[open]").wait_for()
    page.get_by_text("Queijo extra", exact=True).last.wait_for()
    shot("personalizacao")
    page.locator(".catalog-dialog[open] input[type=checkbox]").first.check()
    page.locator(".catalog-dialog[open]").get_by_role("button",name="Adicionar ao carrinho").click()
    page.locator(".catalog-dialog[open]").wait_for(state="hidden")
    visit("/cart.php", "Burger Clássico")
    shot("carrinho")
    visit("/admin/login.php", "Entrar no painel")
    page.locator("#email").fill("admin@example.test")
    page.locator("#password").fill("Senha-exclusiva-CI-123!")
    page.get_by_role("button",name="Entrar",exact=True).click()
    page.get_by_text("Burger Clássico",exact=True).first.wait_for()
    assert urlsplit(page.url).path == "/admin/index.php"
    shot("produtos")
    visit("/admin/painel.php", "Pedidos em tempo real")
    page.get_by_text("Cliente Demo 103",exact=False).first.wait_for(timeout=15000)
    shot("pedidos")
    browser.close()
# Temporary transport through CI logs, only synthetic screenshots.
for file in sorted(out.glob("*.jpg")):
    b = base64.b64encode(file.read_bytes()).decode()
    for i in range(0,len(b),3000):
        print(f"SCREENSHOT {file.name} {i//3000}: {b[i:i+3000]}")
    print(f"SCREENSHOT_END {file.name} {len(b)}")
