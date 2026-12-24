import { expect, test, type BrowserContext, type Page } from "@playwright/test";

type Cookies = Awaited<ReturnType<BrowserContext["cookies"]>>;
let sessao: Cookies = [];

async function entrar(page: Page) {
  await page.goto("/login");
  await page.locator('input[type="text"]').first().fill("111.444.777-35");
  await page.locator('input[type="password"]').fill("Senha1234");
  await page.keyboard.press("Enter");
  await expect(page).not.toHaveURL(/\/login/);
}

test("entra com CPF pontuado, mantém a sessão e sai de verdade", async ({ page, context }) => {
  await entrar(page);
  const cookie = (await context.cookies()).find((item) => item.name === "gj_sessao");
  expect(cookie?.httpOnly).toBe(true);
  expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);

  await page.goto("/agenda");
  await page.reload();
  await expect(page).toHaveURL(/\/agenda/);

  await page.locator(".MuiAvatar-root").first().click();
  await page.getByText("Sair", { exact: true }).last().click();
  await expect(page).not.toHaveURL(/\/agenda/);

  const resposta = await page.request.get("http://127.0.0.1:8000/api/profile", {
    headers: { Authorization: `Bearer ${decodeURIComponent(cookie!.value)}`, Accept: "application/json" },
  });
  expect(resposta.status()).toBe(401);
});

async function usarSessao(page: Page) {
  if (sessao.length === 0) {
    await entrar(page);
    sessao = await page.context().cookies();
    return;
  }

  await page.context().addCookies(sessao);
}

test("cria caso com advogado e cliente e edita em uma gravação", async ({ page }) => {
  await usarSessao(page);
  await page.goto("/casos/novo");
  await page.locator('input[name="titulo"]').fill("Caso de teste");
  await page.locator('input[name="data_abertura"]').fill("2026-01-10");
  await page.getByLabel("Advogado responsável").click();
  await page.getByRole("option", { name: "Advogado Teste" }).click();
  await page.getByLabel("Cliente", { exact: true }).click();
  await page.getByRole("option", { name: /Cliente Teste/ }).click();
  await page.getByRole("button", { name: "Adicionar cliente" }).click();
  await page.getByRole("button", { name: "Criar caso" }).click();
  await expect(page).toHaveURL(/\/casos$/);

  const linha = page.getByRole("row", { name: /Caso de teste/ });
  await expect(linha).toContainText("Advogado Teste");
  await linha.getByRole("button", { name: "Editar" }).click();
  await expect(page.locator('input[name="titulo"]')).toHaveValue("Caso de teste");

  const gravacoes: string[] = [];
  page.on("request", (request) => {
    if (request.url().includes("/api/casos") && request.method() !== "GET") gravacoes.push(request.url());
  });
  await page.locator('input[name="titulo"]').fill("Caso alterado");
  await page.getByRole("button", { name: "Remover cliente do caso" }).click();
  await page.getByLabel("Advogado responsável").click();
  await page.getByRole("option", { name: "Sem advogado definido" }).click();
  await page.getByRole("button", { name: "Salvar alterações" }).click();
  await expect(page).toHaveURL(/\/casos$/);
  expect(gravacoes).toHaveLength(1);

  const alterado = page.getByRole("row", { name: /Caso alterado/ });
  await expect(alterado).not.toContainText("Advogado Teste");
  await alterado.getByRole("button", { name: "Visualizar" }).click();
  await expect(page.getByText("Nenhum cliente vinculado a este caso.")).toBeVisible();
});

test("encerrar caso exige a data de encerramento", async ({ page }) => {
  await usarSessao(page);
  await page.goto("/casos");
  await page.getByRole("row", { name: /Caso para encerrar/ }).getByRole("button", { name: "Editar" }).click();
  await page.getByLabel("Status").click();
  await page.getByRole("option", { name: "Encerrado" }).click();

  const data = page.locator('input[name="data_encerramento"]');
  await expect(data).toHaveAttribute("required", "");
  await page.locator("form").evaluate((form: HTMLFormElement) => { form.noValidate = true; });
  await page.getByRole("button", { name: "Salvar alterações" }).click();
  await expect(page.getByText("Informe a data de encerramento para encerrar o caso.")).toBeVisible();

  await data.fill("2026-02-10");
  await page.getByRole("button", { name: "Salvar alterações" }).click();
  await expect(page).toHaveURL(/\/casos$/);
  await expect(page.getByRole("row", { name: /Caso para encerrar/ })).toContainText("Encerrado");
});

test("caso que não carrega mostra erro e não abre o formulário", async ({ page }) => {
  await usarSessao(page);
  await page.goto("/casos/01a00000-0000-7000-8000-000000000000/editar");
  await expect(page.getByText("Não foi possível carregar os dados")).toBeVisible();
  await expect(page.locator('input[name="titulo"]')).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Tentar novamente" })).toBeVisible();
});

test("compromisso vencido aparece em Atrasados e sai ao ser concluído", async ({ page }) => {
  await usarSessao(page);
  await page.goto("/compromissos");
  await expect(page.getByText("Prazo vencido de teste")).toHaveCount(0);
  await page.getByRole("button", { name: "Atrasados" }).click();
  await expect(page.getByText("Prazo vencido de teste")).toBeVisible();

  await page.getByRole("checkbox").first().check();
  await page.getByRole("button", { name: "Marcar como concluído" }).click();
  await expect(page.getByText("Prazo vencido de teste")).toHaveCount(0);
  await page.getByRole("button", { name: "Todos", exact: true }).click();
  await expect(page.getByText("Prazo vencido de teste")).toBeVisible();
});

test("endereço antigo de novo cliente leva à lista", async ({ page }) => {
  await usarSessao(page);
  await page.goto("/clientes/novo");
  await expect(page).toHaveURL(/\/clientes$/);
  await expect(page.getByText("Cliente Teste")).toBeVisible();
});

test("anexo de publicação em rascunho abre na edição", async ({ page, context }) => {
  await usarSessao(page);
  const criada = await page.request.post("/api/publicacoes", {
    headers: { "X-Requested-With": "XMLHttpRequest", Accept: "application/json" },
    multipart: {
      titulo: "Rascunho de teste",
      autor: "Admin Teste",
      status: "rascunho",
      "anexos[]": { name: "contrato.png", mimeType: "image/png", buffer: Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==", "base64") },
    },
  });
  expect(criada.status(), await criada.text()).toBe(201);
  const { data } = await criada.json();

  await page.goto(`/publicacoes/editar/${data.id}`);
  const aba = context.waitForEvent("page");
  await page.getByText("contrato.png").click();
  const anexo = await aba;
  await anexo.waitForLoadState();
  const resposta = await page.request.get(anexo.url());
  expect(resposta.status()).toBe(200);
  expect(resposta.headers()["content-type"]).toContain("image/png");
});

test("cliente com CNPJ de letras é criado, excluído e restaurado", async ({ page }) => {
  await usarSessao(page);
  await page.goto("/clientes");
  await page.getByRole("button", { name: "Novo cliente" }).click();
  const janela = page.getByRole("dialog");
  await janela.getByLabel(/^Nome/).fill("Empresa Teste");
  await janela.getByLabel(/CPF/).fill("12abc34501de35");
  await expect(janela.getByLabel(/CPF/)).toHaveValue("12.ABC.345/01DE-35");
  await janela.getByLabel(/^E-mail/).fill("empresa@example.test");
  await janela.getByRole("button", { name: /Salvar|Criar|Adicionar/ }).click();

  const linha = page.getByRole("row", { name: /Empresa Teste/ });
  await linha.getByRole("button", { name: "Excluir" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Excluir" }).click();
  await expect(linha).toHaveCount(0);

  await page.getByRole("button", { name: /Excluídos/ }).click();
  await linha.getByRole("button", { name: "Restaurar" }).click();
  await expect(linha).toHaveCount(0);
  await page.goto("/clientes");
  await expect(linha).toBeVisible();
});

test("agenda busca só o mês exibido", async ({ page }) => {
  await usarSessao(page);
  const intervalos: string[] = [];
  page.on("request", (request) => {
    const url = new URL(request.url());
    if (url.pathname === "/api/compromissos" && url.searchParams.has("de")) {
      intervalos.push(`${url.searchParams.get("de")} ${url.searchParams.get("ate")}`);
    } else if (url.pathname === "/api/compromissos") {
      expect(url.searchParams.has("periodo")).toBe(true);
    }
  });

  await page.goto("/agenda");
  await expect.poll(() => intervalos.length).toBeGreaterThan(0);
  const inicial = intervalos[0];
  await page.getByRole("button", { name: "Mês anterior" }).click();
  await expect.poll(() => intervalos.some((intervalo) => intervalo < inicial && intervalo.slice(8, 10) === "01")).toBe(true);
});

const pdfDe = (nome: string, bytes: number) => ({
  name: nome,
  mimeType: "application/pdf",
  buffer: Buffer.concat([Buffer.from("%PDF-1.4\n"), Buffer.alloc(bytes)]),
});

async function preencherCaso(page: Page, titulo: string) {
  await page.goto("/casos/novo");
  await page.locator('input[name="titulo"]').fill(titulo);
  await page.locator('input[name="data_abertura"]').fill("2026-01-10");
}

test("caso aceita vários anexos que somam mais de 10 MB", async ({ page }) => {
  await usarSessao(page);
  await preencherCaso(page, "Caso com anexos grandes");
  await page
    .locator('input[type="file"]')
    .setInputFiles([1, 2, 3].map((numero) => pdfDe(`anexo-${numero}.pdf`, 9_500_000)));
  await page.getByRole("button", { name: "Criar caso" }).click();
  await expect(page).toHaveURL(/\/casos$/, { timeout: 15_000 });
  await expect(page.getByRole("row", { name: /Caso com anexos grandes/ })).toBeVisible();
});

test("anexo é enviado até o fim em conexão lenta", async ({ page, context }) => {
  test.setTimeout(45_000);
  await usarSessao(page);
  await preencherCaso(page, "Caso em conexão lenta");
  await page.locator('input[type="file"]').setInputFiles(pdfDe("anexo.pdf", 9_500_000));
  const rede = await context.newCDPSession(page);
  await rede.send("Network.enable");
  await rede.send("Network.emulateNetworkConditions", {
    offline: false,
    latency: 20,
    downloadThroughput: 5_000_000,
    uploadThroughput: 700_000,
  });
  await page.getByRole("button", { name: "Criar caso" }).click();
  await expect(page).toHaveURL(/\/casos$/, { timeout: 30_000 });
});

test("falha de conexão ao salvar mostra o motivo", async ({ page }) => {
  await usarSessao(page);
  await preencherCaso(page, "Caso sem conexão");
  await page.route("**/api/casos", (route) =>
    route.request().method() === "POST" ? route.abort("connectionfailed") : route.fallback(),
  );
  await page.getByRole("button", { name: "Criar caso" }).click();
  await expect(page.getByText("Não foi possível falar com o servidor.")).toBeVisible();
});

test("tela avisa sobre anexo grande demais e sobre excesso de anexos", async ({ page }) => {
  await usarSessao(page);
  await preencherCaso(page, "Caso com limite");
  const campo = page.locator('input[type="file"]');
  await campo.setInputFiles(pdfDe("enorme.pdf", 11_000_000));
  await expect(page.getByText(/enorme\.pdf.*passa do limite de 10 MB/)).toBeVisible();
  await campo.setInputFiles(
    Array.from({ length: 11 }, (_, indice) => pdfDe(`lote-${indice + 1}.pdf`, 10)),
  );
  await expect(page.getByText(/no máximo 10 arquivos/)).toBeVisible();
  await expect(page.getByTitle(/^lote-/)).toHaveCount(10);
});

test("tela avisa quando os anexos passam de 95 MB no total", async ({ page }) => {
  test.setTimeout(45_000);
  await usarSessao(page);
  await preencherCaso(page, "Caso com limite total");
  const campo = page.locator('input[type="file"]');
  const cinco = (lote: string) =>
    [1, 2, 3, 4, 5].map((numero) => pdfDe(`${lote}-${numero}.pdf`, 9_500_000));
  await campo.setInputFiles(cinco("primeiro"));
  await expect(page.getByTitle(/^primeiro-/)).toHaveCount(5);
  await campo.setInputFiles(cinco("segundo"));
  await expect(page.getByText(/passam de 95 MB no total/)).toBeVisible();
  await expect(page.getByTitle(/^segundo-/)).toHaveCount(4);
});

test("robots e sitemap mostram só as páginas públicas", async ({ request }) => {
  const robots = await (await request.get("/robots.txt")).text();
  expect(robots).toContain("Disallow: /casos");
  expect(robots).toContain("http://127.0.0.1:3010/sitemap.xml");

  const sitemap = await request.get("/sitemap.xml");
  expect(sitemap.status()).toBe(200);
  const texto = await sitemap.text();
  expect(texto).toContain("<loc>http://127.0.0.1:3010/posts</loc>");
  expect(texto).not.toMatch(/\/(casos|clientes|admin)/);
});

test("site público usa um só e-mail e um só WhatsApp", async ({ page }) => {
  await page.goto("/");
  await expect(page.getByText("contato@kdtech.dev")).toBeVisible();
  const enderecos = await page
    .locator('a[href*="wa.me/"]')
    .evaluateAll((links) => links.map((link) => new URL((link as HTMLAnchorElement).href).pathname));
  expect(enderecos.length).toBeGreaterThan(1);
  expect(new Set(enderecos)).toEqual(new Set(["/5533999377986"]));
});

test("política de privacidade informa o responsável e omite dados não preenchidos", async ({ page }) => {
  await page.goto("/");
  await page.getByRole("button", { name: "Política de Privacidade" }).first().click();
  const janela = page.getByRole("dialog");
  await expect(janela.getByText("Responsável pelos dados")).toBeVisible();
  await expect(janela.getByText(/escritório de advocacia que atende por este site.*contato@kdtech\.dev/)).toBeVisible();
  await expect(janela.getByText(/CNPJ/)).toHaveCount(0);
});
