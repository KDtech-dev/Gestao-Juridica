"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import {
  Autocomplete,
  Box,
  Button,
  CircularProgress,
  Container,
  IconButton,
  MenuItem,
  Paper,
  Select,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  TextField,
  Tooltip,
  Typography,
  useTheme,
} from "@mui/material";
import { useForm, useWatch, FormProvider, Controller } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import { Icon } from "@/components/AppIcon";
import { HeaderDashboard } from "@/components/HeaderADM";
import { SidebarDashboard } from "@/components/Sidebar";
import { toast } from "@/utils/toast";
import type { Resolver } from "react-hook-form";
import { formatCpfCnpj, formatNumeroProcesso } from "@/@core/format";
import { createCasoSchema, CreateCasoPayload, updateCasoSchema } from "@/schemas/CasoSchema";
import {
  CasoAnexoType,
  CategoriaType,
  ClienteType,
  PapelClienteCaso,
} from "@/@core/types";
import { getCategorias } from "@/api/ApiCategorias";
import { getAxios } from "@/configs/axios";
import {
  getCasoById,
  getCasoResponsaveis,
  postCaso,
  updateCaso,
} from "@/api/apiCasos";
import { useCarregamentoDeFormulario } from "@/hooks/useCarregamentoDeFormulario";
import FormLoadError from "@/components/errors/FormLoadError";
import type { CompromissoResponsavel } from "@/api/apiCompromissos";
import DeactivatedChip from "@/components/users/DeactivatedChip";
import InputBasico from "@/components/InputBasico";
import InputSingleFile from "@/components/InputSingleFile";
import { useApiErrorTranslator } from "@/utils/translateApiErrors";
import { categoriaNomeParaChave } from "@/constants/categorias";
import { downloadCasoAnexo } from "@/api/apiAnexos";
import {
  ANEXOS_POR_ENVIO,
  ANEXO_TAMANHO_MAXIMO,
  ENVIO_TAMANHO_MAXIMO,
} from "@/constants/anexos";
import DjenCaseCommunications from "@/components/cases/DjenCaseCommunications";


type ViewMode = "create" | "edit" | "view";

type ClienteSelecionado = {
  cliente: ClienteType;
  papel: PapelClienteCaso | null;
};

const STATUS_OPTIONS = [
  "aberto",
  "em_andamento",
  "encerrado",
  "arquivado",
] as const;

const PAPEL_OPTIONS = ["autor", "réu", "interveniente", "testemunha"] as const;
const ANEXOS_TIPOS = ["pdf", "doc", "docx", "jpg", "jpeg", "png"];

type Props = {
  mode: ViewMode;
  casoId?: string;
};

export default function CasoFormView({ mode, casoId }: Props) {
  const tu = useTranslations("common.ui");
  const translateError = useApiErrorTranslator();
  const t = useTranslations("internal.cases.form");
  const tv = useTranslations("validation");
  const tPracticeAreas = useTranslations("internal.profile.practiceAreas");
  const theme = useTheme();
  const router = useRouter();
  const isView = mode === "view";
  const isCreate = mode === "create";
  const { carregando: loading, falhou, concluir, tentarNovamente } =
    useCarregamentoDeFormulario(isCreate ? null : casoId);
  const [responsaveis, setResponsaveis] = useState<CompromissoResponsavel[]>([]);
  const [advogadoInicial, setAdvogadoInicial] = useState<CompromissoResponsavel | null>(null);
  const tRef = useRef(t);
  const [saving, setSaving] = useState(false);
  const [categorias, setCategorias] = useState<CategoriaType[]>([]);
  const [loadingCategorias, setLoadingCategorias] = useState(true);
  const [clientesDisponiveis, setClientesDisponiveis] = useState<ClienteType[]>([]);
  const [loadingClientes, setLoadingClientes] = useState(false);
  const buscaClienteTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const buscaClienteAtual = useRef(0);
  const [clientesSelecionados, setClientesSelecionados] =
    useState<ClienteSelecionado[]>([]);
  const [clientesIniciais, setClientesIniciais] =
    useState<ClienteSelecionado[]>([]);
  const [clienteParaAdicionar, setClienteParaAdicionar] =
    useState<ClienteType | null>(null);
  const [papelParaAdicionar, setPapelParaAdicionar] =
    useState<PapelClienteCaso>("autor");
  const [anexosExistentes, setAnexosExistentes] = useState<CasoAnexoType[]>([]);

  const [jaEncerradoSemData, setJaEncerradoSemData] = useState(false);

  const casoSchema = useMemo(
    () => (isCreate ? createCasoSchema(tv) : updateCasoSchema(tv, jaEncerradoSemData)),
    [isCreate, tv, jaEncerradoSemData],
  );

  const methods = useForm<CreateCasoPayload>({
    resolver: zodResolver(casoSchema) as Resolver<CreateCasoPayload>,
    defaultValues: {
      numero_processo: "",
      titulo: "",
      descricao: "",
      status: "aberto",
      categorias: [],
      data_abertura: "",
      data_encerramento: "",
      advogado_id: "",
      anexos: [],
      anexos_remover: [],
    },
  });

  const {
    handleSubmit,
    reset,
    control,
    getValues,
    setValue,
    formState: { isDirty },
  } = methods;
  const numeroProcessoAtual = useWatch({ control, name: "numero_processo" });
  const statusAtual = useWatch({ control, name: "status" });

  useEffect(() => {
    const loadCategorias = async () => {
      try {
        const { data } = await getCategorias();
        setCategorias(data);
      } catch {
        setCategorias([]);
      } finally {
        setLoadingCategorias(false);
      }
    };

    loadCategorias();
  }, []);

  useEffect(() => () => {
    if (buscaClienteTimer.current) clearTimeout(buscaClienteTimer.current);
  }, []);

  const buscarClientes = (termo: string, atraso: number) => {
    if (buscaClienteTimer.current) clearTimeout(buscaClienteTimer.current);
    const busca = ++buscaClienteAtual.current;
    setLoadingClientes(true);

    buscaClienteTimer.current = setTimeout(() => {
      getAxios()
        .get("/clientes", { params: { per_page: 20, search: termo.trim() || undefined } })
        .then((response) => {
          if (busca === buscaClienteAtual.current) setClientesDisponiveis(response.data?.data ?? []);
        })
        .catch(() => {
          if (busca === buscaClienteAtual.current) setClientesDisponiveis([]);
        })
        .finally(() => {
          if (busca === buscaClienteAtual.current) setLoadingClientes(false);
        });
    }, atraso);
  };

  useEffect(() => {
    tRef.current = t;
  });

  useEffect(() => {
    if (isCreate || !casoId) return;

    let ativo = true;

    getCasoById(casoId)
      .then((caso) => {
        if (!ativo) return;

        reset({
          numero_processo: formatNumeroProcesso(caso.numero_processo ?? ""),
          titulo: caso.titulo ?? "",
          descricao: caso.descricao ?? "",
          status: caso.status ?? "aberto",
          categorias: caso.categorias?.map((c) => c.id) ?? [],
          data_abertura: caso.data_abertura ?? "",
          data_encerramento: caso.data_encerramento ?? "",
          advogado_id: caso.advogado?.id ?? "",
          anexos: [],
          anexos_remover: [],
        });

        const clientes = (caso.clientes ?? []).map((cliente) => ({
          cliente,
          papel: (cliente.papel ?? null) as PapelClienteCaso | null,
        }));

        setClientesSelecionados(clientes);
        setClientesIniciais(clientes);
        setAnexosExistentes(caso.anexos ?? []);
        setJaEncerradoSemData(caso.status === "encerrado" && !caso.data_encerramento);
        setAdvogadoInicial(caso.advogado ?? null);
        concluir(false);
      })
      .catch(() => {
        if (!ativo) return;
        toast.error(tRef.current("errors.load"));
        concluir(true);
      });

    return () => {
      ativo = false;
    };
  }, [isCreate, casoId, reset, concluir]);

  const advogadoInicialId = advogadoInicial?.id ?? null;

  useEffect(() => {
    if (isView || loading) return;

    let ativo = true;

    getCasoResponsaveis(advogadoInicialId)
      .then((lista) => {
        if (ativo) setResponsaveis(lista);
      })
      .catch(() => {
        if (ativo) toast.error(tRef.current("errors.lawyers"));
      });

    return () => {
      ativo = false;
    };
  }, [isView, loading, advogadoInicialId]);

  const opcoesAdvogado =
    advogadoInicial && !responsaveis.some((r) => r.id === advogadoInicial.id)
      ? [advogadoInicial, ...responsaveis]
      : responsaveis;

  const hasClientesChanged = useMemo(() => {
    if (clientesSelecionados.length !== clientesIniciais.length) return true;
    return clientesSelecionados.some((s, i) => {
      const inicial = clientesIniciais[i];
      return (
        !inicial ||
        s.cliente.id !== inicial.cliente.id ||
        s.papel !== inicial.papel
      );
    });
  }, [clientesSelecionados, clientesIniciais]);

  const hasChanges = isDirty || hasClientesChanged;

  const clientesParaAutocomplete = clientesDisponiveis.filter(
    (cliente) => !clientesSelecionados.some((s) => s.cliente.id === cliente.id),
  );

  const handleAddCliente = () => {
    if (!clienteParaAdicionar) return;
    setClientesSelecionados((prev) => [
      ...prev,
      { cliente: clienteParaAdicionar, papel: papelParaAdicionar },
    ]);
    setClienteParaAdicionar(null);
    setPapelParaAdicionar("autor");
  };

  const handleRemoveCliente = (clienteId: string | number) => {
    setClientesSelecionados((prev) =>
      prev.filter((s) => s.cliente.id !== clienteId),
    );
  };

  const handlePapelChange = (
    clienteId: string | number,
    papel: PapelClienteCaso,
  ) => {
    setClientesSelecionados((prev) =>
      prev.map((s) => (s.cliente.id === clienteId ? { ...s, papel } : s)),
    );
  };

  const handleRemoveExistingAnexo = (anexoId: string) => {
    setAnexosExistentes((prev) => prev.filter((a) => a.id !== anexoId));
    setValue(
      "anexos_remover",
      [...(getValues("anexos_remover") ?? []), anexoId],
      { shouldDirty: true },
    );
  };

  const handleViewAnexo = (anexoId: string) => {
    window.open(`/casos/${casoId}/anexos/${anexoId}/visualizar`, "_blank");
  };

  const handleDownloadAnexo = async (anexoId: string, nomeArquivo?: string) => {
    try {
      const data = await downloadCasoAnexo(casoId!, anexoId);
      const blobUrl = URL.createObjectURL(data);
      const link = document.createElement("a");
      link.href = blobUrl;
      link.download = nomeArquivo || "anexo";
      document.body.appendChild(link);
      link.click();
      link.remove();
      URL.revokeObjectURL(blobUrl);
    } catch (err) {
      toast.error(translateError(err) || t("downloadError"));
    }
  };

  const onSubmitForm = async (values: CreateCasoPayload) => {
    setSaving(true);

    try {
      const payload: CreateCasoPayload = {
        ...values,
        numero_processo: values.numero_processo || null,
        data_encerramento: values.data_encerramento || null,
        advogado_id: values.advogado_id || null,
        clientes: clientesSelecionados.map(({ cliente, papel }) => ({
          id: String(cliente.id),
          papel: papel ?? "autor",
        })),
      };

      if (isCreate) {
        await postCaso(payload);
      } else {
        await updateCaso(casoId!, payload);
      }

      toast.success(isCreate ? t("toast.created") : t("toast.updated"));
      router.push(`/casos`);
    } catch (err) {
      toast.error(translateError(err) || t(isCreate ? "errors.create" : "errors.update"));
    } finally {
      setSaving(false);
    }
  };

  const titleMap: Record<ViewMode, string> = {
    create: t("title.create"),
    edit: t("title.edit"),
    view: t("title.view"),
  };

  if (falhou) {
    return <FormLoadError activeKey="casos" backHref="/casos" onRetry={tentarNovamente} />;
  }

  if (loading) {
    return (
      <Box
        sx={{
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          minHeight: "100vh",
        }}
      >
        <CircularProgress />
      </Box>
    );
  }

  return (
    <Box sx={{ bgcolor: "background.default", minHeight: "100vh" }}>
      <SidebarDashboard activeKey="casos" />

      <Box sx={{ ml: { xs: 0, md: "280px" }, minWidth: 0 }}>
        <HeaderDashboard />

        <Container maxWidth={false} sx={{ px: { xs: 2, md: 4 }, py: 3.2 }}>
          <Stack direction="row" alignItems="center" spacing={1.5} mb={3.5}>
            <IconButton aria-label={tu("back")} onClick={() => router.push("/casos")}>
              <Icon icon="mdi:arrow-left" width={22} />
            </IconButton>
            <Typography
              variant="h4"
              fontWeight={800}
              sx={{ color: "text.primary" }}
            >
              {titleMap[mode]}
            </Typography>
          </Stack>

          <FormProvider {...methods}>
            <Box
              component="form"
              onSubmit={handleSubmit(onSubmitForm)}
              sx={{ display: "flex", flexDirection: "column", gap: 3 }}
            >
              <Paper
                elevation={0}
                sx={{
                  borderRadius: "20px",
                  border: `1px solid ${theme.palette.divider}`,
                  p: 3,
                }}
              >
                <Typography fontWeight={700} mb={2}>
                  {t("sections.data")}
                </Typography>

                <Box
                  sx={{
                    display: "grid",
                    gridTemplateColumns: { xs: "1fr", sm: "repeat(2, 1fr)" },
                    gap: 2,
                  }}
                >
                  <Box sx={{ gridColumn: "1 / -1" }}>
                    <InputBasico
                      field="titulo"
                      placeholder={t("fields.title")}
                      label={t("fields.title")}
                      required={!isView}
                      disabled={isView}
                      maxLength={255}
                    />
                  </Box>

                  <Controller
                    name="numero_processo"
                    control={control}
                    render={({ field, fieldState }) => (
                      <TextField
                        {...field}
                        value={
                          isView
                            ? formatNumeroProcesso(field.value ?? "")
                            : (field.value ?? "")
                        }
                        label={t("fields.processNumber")}
                        disabled={isView}
                        error={!!fieldState.error}
                        helperText={fieldState.error?.message}
                        inputProps={{ maxLength: 25 }}
                        onChange={(e) =>
                          field.onChange(formatNumeroProcesso(e.target.value))
                        }
                      />
                    )}
                  />

                  <InputBasico
                    field="status"
                    label={t("fields.status")}
                    select
                    disabled={isView}
                  >
                    {STATUS_OPTIONS.map((status) => (
                      <MenuItem key={status} value={status}>
                        {t(`status.${status}`)}
                      </MenuItem>
                    ))}
                  </InputBasico>

                  <InputBasico
                    field="data_abertura"
                    label={t("fields.openingDate")}
                    type="date"
                    required={!isView}
                    disabled={isView}
                  />

                  <InputBasico
                    field="data_encerramento"
                    label={t("fields.closingDate")}
                    type="date"
                    required={!isView && statusAtual === "encerrado" && !jaEncerradoSemData}
                    disabled={isView}
                  />

                  <Box sx={{ gridColumn: "1 / -1" }}>
                    <InputBasico
                      field="advogado_id"
                      label={t("fields.lawyer")}
                      select
                      disabled={isView}
                      SelectProps={{ displayEmpty: true }}
                    >
                      <MenuItem value="">{t("fields.noLawyer")}</MenuItem>
                      {opcoesAdvogado.map((opcao) => (
                        <MenuItem key={opcao.id} value={opcao.id}>
                          <Stack direction="row" alignItems="center" gap={1}>
                            {opcao.name}
                            {opcao.desativado && <DeactivatedChip />}
                          </Stack>
                        </MenuItem>
                      ))}
                    </InputBasico>
                  </Box>

                  <Box sx={{ gridColumn: "1 / -1" }}>
                    <Controller
                      name="categorias"
                      control={control}
                      render={({ field }) => {
                        const selectedIds = Array.isArray(field.value)
                          ? field.value
                          : [];
                        const selectedCategorias = categorias.filter((c) =>
                          selectedIds.includes(c.id),
                        );

                        return (
                          <Autocomplete
                            multiple
                            loading={loadingCategorias}
                            options={categorias}
                            getOptionLabel={(option) => {
                              const chave = categoriaNomeParaChave[option.nome];
                              return chave
                                ? tPracticeAreas(chave)
                                : option.nome;
                            }}
                            isOptionEqualToValue={(option, value) =>
                              option.id === value.id
                            }
                            value={selectedCategorias}
                            onChange={(_, value) => {
                              field.onChange(value.map((c) => c.id));
                            }}
                            disabled={isView || loadingCategorias}
                            renderInput={(params) => (
                              <TextField
                                {...params}
                                label={t("fields.categories")}
                                placeholder={
                                  selectedCategorias.length
                                    ? ""
                                    : t("fields.categories")
                                }
                                InputLabelProps={{ shrink: true }}
                                InputProps={{
                                  ...params.InputProps,
                                  endAdornment: (
                                    <>
                                      {loadingCategorias && (
                                        <CircularProgress size={18} />
                                      )}
                                      {params.InputProps.endAdornment}
                                    </>
                                  ),
                                }}
                              />
                            )}
                          />
                        );
                      }}
                    />
                  </Box>

                  <Box sx={{ gridColumn: "1 / -1" }}>
                    <InputBasico
                      field="descricao"
                      label={t("fields.description")}
                      disabled={isView}
                      multiline
                      minRows={3}
                    />
                  </Box>
                </Box>
              </Paper>

              {isView && casoId && (
                <DjenCaseCommunications
                  casoId={casoId}
                  hasProcessNumber={String(numeroProcessoAtual ?? "").replace(/\D/g, "").length === 20}
                />
              )}

              <Paper
                elevation={0}
                sx={{
                  borderRadius: "20px",
                  border: `1px solid ${theme.palette.divider}`,
                  p: 3,
                }}
              >
                <Typography fontWeight={700} mb={2}>
                  {t("sections.clients")}
                </Typography>

                {!isView && (
                  <Stack
                    direction={{ xs: "column", sm: "row" }}
                    spacing={1.5}
                    alignItems={{ xs: "stretch", sm: "flex-start" }}
                    mb={2}
                  >
                    <Autocomplete
                      sx={{ flex: 1 }}
                      options={clientesParaAutocomplete}
                      getOptionLabel={(option) =>
                        `${option.name} - ${formatCpfCnpj(option.cpf_cnpj)}`
                      }
                      value={clienteParaAdicionar}
                      onChange={(_, value) => setClienteParaAdicionar(value)}
                      onOpen={() => buscarClientes("", 0)}
                      onInputChange={(_, value, reason) => {
                        if (reason === "input") buscarClientes(value, 350);
                      }}
                      filterOptions={(options) => options}
                      isOptionEqualToValue={(option, value) => option.id === value.id}
                      noOptionsText={loadingClientes ? t("fields.searchingClients") : t("fields.noClientsFound")}
                      loading={loadingClientes}
                      renderInput={(params) => (
                        <TextField
                          {...params}
                          label={t("fields.selectClient")}
                          placeholder={t("fields.selectClientPlaceholder")}
                        />
                      )}
                    />

                    <Select
                      value={papelParaAdicionar}
                      onChange={(e) =>
                        setPapelParaAdicionar(
                          e.target.value as PapelClienteCaso,
                        )
                      }
                      sx={{ minWidth: { xs: "100%", sm: 180 } }}
                    >
                      {PAPEL_OPTIONS.map((papel) => (
                        <MenuItem key={papel} value={papel}>
                          {t(`papel.${papel}`)}
                        </MenuItem>
                      ))}
                    </Select>

                    <Button
                      variant="outlined"
                      onClick={handleAddCliente}
                      disabled={!clienteParaAdicionar}
                      startIcon={<Icon icon="mdi:plus" width={18} />}
                      sx={{ whiteSpace: "nowrap" }}
                    >
                      {t("actions.addClient")}
                    </Button>
                  </Stack>
                )}

                <TableContainer>
                  <Table>
                    <TableHead>
                      <TableRow>
                        <TableCell>{t("table.client")}</TableCell>
                        <TableCell>{t("table.document")}</TableCell>
                        <TableCell>{t("table.role")}</TableCell>
                        {!isView && (
                          <TableCell align="right">
                            {t("table.actions")}
                          </TableCell>
                        )}
                      </TableRow>
                    </TableHead>

                    <TableBody>
                      {clientesSelecionados.length === 0 && (
                        <TableRow>
                          <TableCell colSpan={isView ? 3 : 4} align="center">
                            {t("clients.empty")}
                          </TableCell>
                        </TableRow>
                      )}

                      {clientesSelecionados.map(({ cliente, papel }) => (
                        <TableRow key={cliente.id}>
                          <TableCell>
                            <Typography fontWeight={600}>
                              {cliente.name}
                            </Typography>
                          </TableCell>

                          <TableCell sx={{ fontFamily: "monospace" }}>
                            {formatCpfCnpj(cliente.cpf_cnpj)}
                          </TableCell>

                          <TableCell>
                            {isView ? (
                              t(`papel.${papel ?? "autor"}`)
                            ) : (
                              <Select
                                size="small"
                                value={papel ?? "autor"}
                                onChange={(e) =>
                                  handlePapelChange(
                                    cliente.id,
                                    e.target.value as PapelClienteCaso,
                                  )
                                }
                              >
                                {PAPEL_OPTIONS.map((p) => (
                                  <MenuItem key={p} value={p}>
                                    {t(`papel.${p}`)}
                                  </MenuItem>
                                ))}
                              </Select>
                            )}
                          </TableCell>

                          {!isView && (
                            <TableCell align="right">
                              <IconButton aria-label={tu("removeClient")}
                                size="small"
                                onClick={() => handleRemoveCliente(cliente.id)}
                              >
                                <Icon icon="mdi:close" width={18} />
                              </IconButton>
                            </TableCell>
                          )}
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </TableContainer>
              </Paper>

              <Paper
                elevation={0}
                sx={{
                  borderRadius: "20px",
                  border: `1px solid ${theme.palette.divider}`,
                  p: 3,
                }}
              >
                <Typography fontWeight={700} mb={2}>
                  {t("sections.attachments")}
                </Typography>

                <Controller
                  name="anexos"
                  control={control}
                  render={({ field }) => (
                    <InputSingleFile
                      multiple
                      values={field.value ?? []}
                      onFilesChange={field.onChange}
                      onlyView={isView}
                      tipos_aceitos={ANEXOS_TIPOS}
                      maxSize={ANEXO_TAMANHO_MAXIMO}
                      maxFiles={ANEXOS_POR_ENVIO}
                      maxTotalSize={ENVIO_TAMANHO_MAXIMO}
                      label={t("fields.attachments")}
                      helperText={t("fields.attachmentsHelper")}
                    />
                  )}
                />
              </Paper>
              {anexosExistentes.length > 0 && (
                <Stack spacing={1.5} mt={2}>
                  {anexosExistentes.map((anexo) => {
                    return (
                      <Box
                        key={anexo.id}
                        sx={{
                          width: "100%",
                          bgcolor: "background.paper",
                          border: "1px solid",
                          borderColor: "divider",
                          borderRadius: 2,
                          px: 1.5,
                          py: 1,
                          display: "flex",
                          justifyContent: "space-between",
                          alignItems: "center",
                        }}
                      >
                        <Typography
                          sx={{
                            flex: 1,
                            minWidth: 0,
                            pr: 1,
                            overflow: "hidden",
                            textOverflow: "ellipsis",
                            whiteSpace: "nowrap",
                            cursor: "pointer",
                            color: "secondary.main",
                            ":hover": {
                              color: "primary.dark",
                            },
                          }}
                          title={anexo.nome ?? ""}
                          onClick={() => handleViewAnexo(String(anexo.id))}
                        >
                          {anexo.nome || tu("attachment")}
                        </Typography>

                        <Stack direction="row" spacing={0.5}>
                          <Tooltip title={tu("view")}>
                            <IconButton
                              size="small"
                              onClick={() => handleViewAnexo(String(anexo.id))}
                            >
                              <Icon
                                icon="mdi:eye-outline"
                                width="1em"
                                height="1em"
                              />
                            </IconButton>
                          </Tooltip>

                          <Tooltip title={tu("download")}>
                            <IconButton
                              size="small"
                              onClick={(e) => {
                                e.stopPropagation();
                                handleDownloadAnexo(String(anexo.id), anexo.nome);
                              }}
                            >
                              <Icon icon="mdi:download-outline" width="1em" height="1em" />
                            </IconButton>
                          </Tooltip>

                          {!isView && (
                            <Tooltip title={tu("delete")}>
                              <IconButton
                                size="small"
                                color="error"
                                onClick={() =>
                                  handleRemoveExistingAnexo(String(anexo.id))
                                }
                              >
                                <Icon
                                  icon="mdi:delete-outline"
                                  width="1em"
                                  height="1em"
                                />
                              </IconButton>
                            </Tooltip>
                          )}
                        </Stack>
                      </Box>
                    );
                  })}

                </Stack>
              )}
              {!isView && (
                <Stack direction="row" justifyContent="flex-end" spacing={1.5}>
                  <Button
                    variant="outlined"
                    onClick={() => router.push("/casos")}
                  >
                    {t("actions.cancel")}
                  </Button>
                  <Button
                    type="submit"
                    variant="contained"
                    disabled={saving || (!isCreate && !hasChanges)}
                  >
                    {saving
                      ? t("actions.saving")
                      : isCreate
                        ? t("actions.create")
                        : t("actions.save")}
                  </Button>
                </Stack>
              )}
            </Box>
          </FormProvider>
        </Container>
      </Box>
    </Box>
  );
}
