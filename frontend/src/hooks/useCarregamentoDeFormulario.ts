"use client";

import { useCallback, useState } from "react";

export function useCarregamentoDeFormulario(id: string | null | undefined) {
  const [tentativa, setTentativa] = useState(0);
  const [resultado, setResultado] = useState<{ chave: string; falhou: boolean } | null>(null);
  const chave = id ? `${id}|${tentativa}` : null;

  const concluir = useCallback(
    (falhou: boolean) => {
      if (chave) setResultado({ chave, falhou });
    },
    [chave],
  );
  const tentarNovamente = useCallback(() => setTentativa((atual) => atual + 1), []);

  return {
    carregando: chave !== null && resultado?.chave !== chave,
    falhou: chave !== null && resultado?.chave === chave && resultado.falhou,
    concluir,
    tentarNovamente,
  };
}
