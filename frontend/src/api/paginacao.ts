type Pagina<T> = { data?: T[]; meta?: { last_page?: number } };

export async function buscarTodasAsPaginas<T>(
  buscar: (page: number) => Promise<Pagina<T>>,
): Promise<T[]> {
  const itens: T[] = [];
  let page = 1;
  let ultima = 1;

  do {
    const resposta = await buscar(page);
    itens.push(...(resposta.data ?? []));
    ultima = resposta.meta?.last_page ?? page;
    page += 1;
  } while (page <= ultima);

  return itens;
}
