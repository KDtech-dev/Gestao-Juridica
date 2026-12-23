"use client";

import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
  Compromisso,
  CompromissoPayload,
  CompromissoVisao,
  createCompromisso,
  deleteCompromisso,
  listCompromissos,
  updateCompromisso,
} from "@/api/apiCompromissos";
import { getApiErrorMessage } from "@/configs/ApiError";
import { useAuthContext } from "@/context/AuthContext";
import { sortByDate } from "./Agenda";
import { AgendaPeriod } from "@/@core/types";


function useCompromissoList(
  key: string,
  enabled: boolean,
  fetcher: () => Promise<Compromisso[]>,
) {
  const [data, setData] = useState<Compromisso[]>([]);
  const [settledKey, setSettledKey] = useState<string | null>(null);
  const loading = settledKey !== key;
  const [error, setError] = useState<string | null>(null);
  const [version, setVersion] = useState(0);

  const fetcherRef = useRef(fetcher);
  useEffect(() => {
    fetcherRef.current = fetcher;
  });
  useEffect(() => {
    if (!enabled) return;
    let cancelled = false;

    fetcherRef
      .current()
      .then((result) => {
        if (cancelled) return;
        setData(result);
        setError(null);
      })
      .catch((err) => {
        if (!cancelled) setError(getApiErrorMessage(err));
      })
      .finally(() => {
        if (!cancelled) setSettledKey(key);
      });

    return () => {
      cancelled = true;
    };
  }, [key, enabled, version]);

  const refetch = useCallback(() => setVersion((v) => v + 1), []);

  return { data, loading, error, refetch };
}

function useAsyncAction<A, R>(fn: (arg: A) => Promise<R>) {
  const [pending, setPending] = useState(false);

  const run = useCallback(
    async (arg: A) => {
      setPending(true);
      try {
        return await fn(arg);
      } finally {
        setPending(false);
      }
    },
    [fn],
  );

  return { run, pending };
}

interface UpdateArgs {
  id: Compromisso["id"];
  payload: CompromissoPayload;
}

function isoDate(date: Date): string {
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");

  return `${date.getFullYear()}-${month}-${day}`;
}

export function useAgendaData(
  visao: CompromissoVisao,
  period: AgendaPeriod,
  visibleMonth: Date,
  selectedDate: Date,
) {
  const { isAuthenticated, loading: authLoading } = useAuthContext();
  const enabled = isAuthenticated && !authLoading;

  const year = visibleMonth.getFullYear();
  const month = visibleMonth.getMonth();
  const de = isoDate(new Date(year, month, 1));
  const ate = isoDate(new Date(year, month + 1, 0));
  const dia = isoDate(selectedDate);
  const diaForaDoMes = dia < de || dia > ate;

  const monthList = useCompromissoList(`month:${visao}:${de}`, enabled, () =>
    listCompromissos(visao, { de, ate }),
  );
  const dayList = useCompromissoList(
    `day:${visao}:${dia}`,
    enabled && diaForaDoMes,
    () => listCompromissos(visao, { de: dia, ate: dia }),
  );
  const upcomingRaw = useCompromissoList(
    `upcoming:${visao}:${period}`,
    enabled,
    () => listCompromissos(visao, { periodo: period }),
  );

  const upcomingData = useMemo(
    () => sortByDate(upcomingRaw.data),
    [upcomingRaw.data],
  );

  const refetchMonth = monthList.refetch;
  const refetchDay = dayList.refetch;
  const refetchUpcoming = upcomingRaw.refetch;
  const invalidate = useCallback(() => {
    refetchMonth();
    refetchDay();
    refetchUpcoming();
  }, [refetchMonth, refetchDay, refetchUpcoming]);

  const create = useAsyncAction(
    useCallback(
      async (payload: CompromissoPayload) => {
        const created = await createCompromisso(payload);
        invalidate();
        return created;
      },
      [invalidate],
    ),
  );

  const update = useAsyncAction(
    useCallback(
      async ({ id, payload }: UpdateArgs) => {
        const updated = await updateCompromisso(id, payload);
        invalidate();
        return updated;
      },
      [invalidate],
    ),
  );

  const remove = useAsyncAction(
    useCallback(
      async (id: Compromisso["id"]) => {
        await deleteCompromisso(id);
        invalidate();
      },
      [invalidate],
    ),
  );

  return {
    month: { data: monthList.data, error: monthList.error },
    day: diaForaDoMes
      ? { data: dayList.data, error: dayList.error }
      : { data: monthList.data, error: monthList.error },
    upcoming: {
      data: upcomingData,
      loading: upcomingRaw.loading,
      error: upcomingRaw.error,
    },
    create,
    update,
    remove,
  };
}

export type AgendaData = ReturnType<typeof useAgendaData>;