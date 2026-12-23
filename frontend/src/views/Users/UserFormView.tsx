"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import {
  Autocomplete,
  Avatar,
  Box,
  Button,
  Chip,
  CircularProgress,
  Container,
  FormControl,
  FormControlLabel,
  FormHelperText,
  FormLabel,
  IconButton,
  InputLabel,
  MenuItem,
  Paper,
  Radio,
  RadioGroup,
  Select,
  Stack,
  TextField,
  Typography,
  useTheme,
} from "@mui/material";
import { Controller, FormProvider, useForm, useWatch } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import type { Resolver } from "react-hook-form";
import { useLocale, useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import { Icon } from "@/components/AppIcon";
import { HeaderDashboard } from "@/components/HeaderADM";
import { SidebarDashboard } from "@/components/Sidebar";
import InputBasico from "@/components/InputBasico";
import LocalizedDatePicker from "@/components/LocalizedDatePicker";
import InviteStatus from "@/components/users/InviteStatus";
import PasswordVisibilityAdornment from "@/components/PasswordVisibilityAdornment";
import PickColor from "@/components/PickColor";
import ExtraPermissionsModal from "@/components/modals/ExtraPermissionsModal";
import { getPermissionCatalog, getRolePermissions, getUserById, postFotoPerfil, postUser, updateUser } from "@/api/ApiUsers";
import { getCategorias } from "@/api/ApiCategorias";
import type { CategoriaType, RoleType, UserType } from "@/@core/types";
import type { PermissionCatalogEntry } from "@/api/ApiUsers";
import { formatCpf, formatTelefone } from "@/@core/format";
import { categoriaNomeParaChave } from "@/constants/categorias";
import { useApiErrorTranslator } from "@/utils/translateApiErrors";
import { useCarregamentoDeFormulario } from "@/hooks/useCarregamentoDeFormulario";
import FormLoadError from "@/components/errors/FormLoadError";
import { toast } from "@/utils/toast";
import { CreateUserPayload, UpdateUserPayload, createUserSchema, UF_SIGLAS, updateUserSchema } from "@/schemas/UserSchema";
import { profileColorName, profileColorTextColor } from "@/constants/profileColors";
import usePermission from "@/@core/hooks/custom/usePermission";
import { PROFILE_COLORS } from "@/constants/profileColors";

type Mode = "create" | "edit" | "view";
type Props = { mode: Mode; userId?: string };

export default function UserFormView({ mode, userId }: Props) {
  const tu = useTranslations("common.ui");
  const t = useTranslations("internal.users");
  const locale = useLocale() as "pt" | "en" | "es";
  const tf = useTranslations("internal.users.form");
  const td = useTranslations("internal.users.dialog");
  const tv = useTranslations("validation");
  const tp = useTranslations("internal.profile.practiceAreas");
  const router = useRouter();
  const theme = useTheme();
  const translateError = useApiErrorTranslator();
  const { hasPermission } = usePermission();
  const canManagePermissions = hasPermission("permissoes.gerenciar");
  const canEditUser = hasPermission("usuarios.editar");
  const canCreateUser = hasPermission("usuarios.criar");
  const isCreate = mode === "create";
  const isView = mode === "view";
  const { carregando: loading, falhou, concluir, tentarNovamente } =
    useCarregamentoDeFormulario(isCreate ? null : userId);
  const messages = useRef({ tf, translateError });
  const [saving, setSaving] = useState(false);
  const [permissionModalOpen, setPermissionModalOpen] = useState(false);
  const [visiblePasswords, setVisiblePasswords] = useState({ password: false, confirmation: false });
  const [permissionModalKey, setPermissionModalKey] = useState(0);
  const [permissionCatalog, setPermissionCatalog] = useState<PermissionCatalogEntry[]>([]);
  const [categorias, setCategorias] = useState<CategoriaType[]>([]);
  const [user, setUser] = useState<UserType | null>(null);
  const [avatarPreview, setAvatarPreview] = useState<string | null>(null);
  const [avatarFile, setAvatarFile] = useState<File | null>(null);
  const [avatarHovered, setAvatarHovered] = useState(false);

  const schema = useMemo(
    () => (isCreate ? createUserSchema(tv) : updateUserSchema(tv)),
    [isCreate, tv],
  );
  const methods = useForm<CreateUserPayload | UpdateUserPayload>({
    resolver: zodResolver(schema) as Resolver<CreateUserPayload | UpdateUserPayload>,
    defaultValues: defaults(null),
    mode: "onChange",
  });
  const { reset } = methods;
  const role = useWatch({ control: methods.control, name: "role" }) as RoleType | undefined;
  const corPerfil = useWatch({ control: methods.control, name: "cor_perfil" });
  const passwordMode = useWatch({ control: methods.control, name: "modo_senha" });
  const watchedPermissions = useWatch({ control: methods.control, name: "permissions" });
  const permissions = useMemo(() => watchedPermissions ?? [], [watchedPermissions]);
  const isAdminRole = role === "admin";
  const permissionRole = canManagePermissions && (isAdminRole || role === "advogado" || role === "funcionario") ? role : null;
  const [rolePermissionsState, setRolePermissionsState] = useState<{ role: string; names: string[]; failed: boolean } | null>(null);
  const rolePermissionsLoaded = !!permissionRole && rolePermissionsState?.role === permissionRole;
  const rolePermissions = rolePermissionsLoaded ? rolePermissionsState.names : [];
  const rolePermissionsFailed = rolePermissionsLoaded && rolePermissionsState.failed;
  const blockedExtras = useMemo(() => permissionCatalog.filter((entry) => !entry.extra_allowed).map((entry) => entry.name), [permissionCatalog]);
  const extraPermissions = permissions.filter((permission) => !rolePermissions.includes(permission) && !blockedExtras.includes(permission));

  useEffect(() => {
    if (!permissionRole) return;
    let ativo = true;

    getRolePermissions(permissionRole)
      .then((names) => {
        if (ativo) setRolePermissionsState({ role: permissionRole, names, failed: false });
      })
      .catch(() => {
        if (ativo) setRolePermissionsState({ role: permissionRole, names: [], failed: true });
      });

    return () => {
      ativo = false;
    };
  }, [permissionRole]);

  useEffect(() => {
    messages.current = { tf, translateError };
  });

  useEffect(() => {
    let active = true;

    if (canManagePermissions) {
      getPermissionCatalog()
        .then((catalog) => {
          if (active) setPermissionCatalog(catalog);
        })
        .catch((error) => {
          if (!active) return;
          const { tf: translate, translateError: translateApiError } = messages.current;
          toast.error(translateApiError(error) || translate("errors.permissions"));
        });
    }
    getCategorias()
      .then((response) => {
        if (active) setCategorias(response.data);
      })
      .catch(() => {
        if (active) setCategorias([]);
      });

    return () => {
      active = false;
    };
  }, [canManagePermissions]);

  useEffect(() => {
    if (isCreate || !userId) return;

    let active = true;
    getUserById(userId)
      .then((response) => {
        if (!active) return;
        setUser(response.data);
        reset(defaults(response.data));
        setAvatarPreview(response.data.foto_perfil_url ?? null);
        concluir(false);
      })
      .catch((error) => {
        if (!active) return;
        const { tf: translate, translateError: translateApiError } = messages.current;
        toast.error(translateApiError(error) || translate("errors.load"));
        concluir(true);
      });

    return () => { active = false; };
  }, [isCreate, userId, reset, concluir]);

  const handleAvatarSelect = (file?: File) => {
    if (!file) return;
    setAvatarFile(file);
    setAvatarPreview(URL.createObjectURL(file));
  };

  const onSubmit = methods.handleSubmit(async (values) => {
    if (isCreate ? !canCreateUser : !canEditUser) return;
    setSaving(true);
    try {
      const usesExtras = values.role === "advogado" || values.role === "funcionario";
      const extras = usesExtras
        ? (values.permissions ?? []).filter((permission) => !rolePermissions.includes(permission) && !blockedExtras.includes(permission))
        : [];
      const payload = {
        ...values,
        permissions: canManagePermissions ? extras : undefined,
        advogado: values.role === "advogado" ? values.advogado : undefined,
        funcionario: values.role === "funcionario" ? values.funcionario : undefined,
      };
      let saved: UserType;
      let inviteSent = true;
      let confirmationSent: boolean | null = null;

      if (isCreate) {
        const response = await postUser(payload as CreateUserPayload);
        saved = response.data;
        inviteSent = response.meta?.convite_enviado !== false;
        if ("modo_senha" in values && values.modo_senha === "definir") confirmationSent = response.meta?.confirmacao_enviada !== false;
      } else {
        const response = await updateUser(userId!, payload as UpdateUserPayload);
        saved = response.data;
      }

      if (avatarFile) {
        try {
          await postFotoPerfil(String(saved.id), avatarFile);
        } catch (photoError) {
          const reason = translateError(photoError) || t("toast.photoUnknownReason");
          toast.warning(t(isCreate ? "toast.photoFailedCreated" : "toast.photoFailedUpdated", { reason }));
          if (isCreate) router.push(`/users/${saved.id}/edit`);
          return;
        }
      }

      if (isCreate && (!inviteSent || confirmationSent === false)) {
        toast.warning(t(confirmationSent === false ? "toast.confirmationFailed" : "toast.inviteFailed"));
        router.push(`/users/${saved.id}/edit`);
        return;
      }

      if (isCreate && confirmationSent) {
        toast.success(t("toast.createdConfirmationSent", { email: saved.email }));
        router.push("/users");
        return;
      }

      if (!isCreate && saved.email_pendente && saved.email_pendente !== user?.email_pendente) {
        toast.info(t("toast.emailChangePending", { email: saved.email_pendente }));
      }

      toast.success(isCreate ? t("toast.created") : t("toast.updated"));
      router.push("/users");
    } catch (error) {
      toast.error(translateError(error) || tf("errors.save"));
    } finally {
      setSaving(false);
    }
  }, (errors) => {
    toast.error(firstErrorMessage(errors) ?? tf("errors.reviewFields"));
  });

  const pageTitle = mode === "create" ? tf("title.create") : mode === "edit" ? tf("title.edit") : tf("title.view");
  const roleFieldsEnabled = role === "advogado" || role === "funcionario";
  const corPerfilText = profileColorTextColor(corPerfil);
  const bannerBackground = corPerfil
    ? `linear-gradient(90deg, ${corPerfil} 0%, ${corPerfil}99 100%)`
    : "linear-gradient(90deg, #2563eb 0%, #60a5fa 100%)";

  if (falhou) {
    return <FormLoadError activeKey="users" backHref="/users" onRetry={tentarNovamente} />;
  }

  if (loading) {
    return <Box sx={{ minHeight: "100vh", display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  return (
    <Box sx={{ bgcolor: "background.default", minHeight: "100vh" }}>
      <SidebarDashboard activeKey="users" />
      <Box sx={{ ml: { xs: 0, md: "280px" }, minWidth: 0 }}>
        <HeaderDashboard showSearch={false} />
        <Container maxWidth={false} sx={{ px: { xs: 2, md: 4 }, py: 3.2 }}>
          <Stack direction="row" alignItems="center" spacing={1.5} mb={3.5}>
            <IconButton aria-label={tu("back")} onClick={() => router.push("/users")}><Icon icon="mdi:arrow-left" width={22} /></IconButton>
            <Box>
              <Typography variant="h4" fontWeight={800} color="text.primary">{pageTitle}</Typography>
              {user && <Typography color="text.secondary">{user.name}</Typography>}
            </Box>
          </Stack>

          <FormProvider {...methods}>
            <Box component="form" onSubmit={onSubmit} sx={{ display: "flex", flexDirection: "column", gap: 3 }}>
              <Paper elevation={0} sx={{ borderRadius: "20px", border: `1px solid ${theme.palette.divider}`, overflow: "hidden", p: 0 }}>
                <Box sx={{ minHeight: 112, background: bannerBackground, borderBottom: corPerfil?.toLowerCase() === "#ffffff" ? "1px solid rgba(0,0,0,0.12)" : "none", display: "flex", alignItems: "center", justifyContent: "space-between", gap: 2, px: { xs: 2, md: 3 } }}>
                  <Typography fontWeight={700} fontSize="1.35rem" sx={{ color: corPerfilText }}>{tf("sections.account")}</Typography>
                  {!isView ? <PickColor name="cor_perfil" scope="users" excludeUserId={isCreate ? undefined : userId} defaultColor={user?.cor_perfil ?? "#2563eb"} textColor={corPerfilText} /> : (
                    <Stack direction="row" spacing={1} alignItems="center">
                      <Box sx={{ width: 28, height: 28, borderRadius: "50%", bgcolor: corPerfil ?? "#2563eb", border: "2px solid", borderColor: corPerfil?.toLowerCase() === "#ffffff" ? "rgba(0,0,0,0.35)" : "rgba(255,255,255,0.8)" }} />
                      <Typography variant="caption" sx={{ color: corPerfilText }}>{profileColorName(corPerfil, locale)}</Typography>
                    </Stack>
                  )}
                </Box>
                <Box sx={{ p: { xs: 2, md: 3 } }}>
                <Box sx={{ display: "grid", gridTemplateColumns: { xs: "1fr", md: "230px minmax(0, 1fr)" }, gap: { xs: 3, md: 4 }, alignItems: "stretch" }}>
                  <Stack alignItems="center" spacing={1.5}>
                    <Box
                      component={isView ? "div" : "label"}
                      onMouseEnter={() => !isView && setAvatarHovered(true)}
                      onMouseLeave={() => setAvatarHovered(false)}
                      sx={{ position: "relative", display: "inline-flex", borderRadius: "50%", cursor: isView ? "default" : "pointer" }}
                    >
                      <Avatar
                        src={avatarPreview ?? undefined}
                        sx={{ width: 180, height: 180, border: "4px solid", borderColor: "background.paper", boxShadow: theme.shadows[2], fontSize: "3rem", transition: "filter 0.2s", filter: avatarHovered ? "brightness(0.75)" : "none" }}
                      >{user?.name?.[0]?.toUpperCase()}</Avatar>
                      {!isView && <>
                        <Box sx={{ position: "absolute", inset: 0, borderRadius: "50%", display: "flex", alignItems: "center", justifyContent: "center", opacity: avatarHovered ? 1 : 0, transition: "opacity 0.2s", pointerEvents: "none" }}>
                          <Icon icon="mdi:camera" width={30} color="#fff" />
                        </Box>
                        <Box sx={{ position: "absolute", bottom: 6, right: 6, width: 30, height: 30, borderRadius: "50%", bgcolor: "primary.main", border: "2px solid #fff", display: "flex", alignItems: "center", justifyContent: "center", boxShadow: 1 }}>
                          <Icon icon="mdi:plus" width={16} color="#fff" />
                        </Box>
                        <input hidden type="file" accept="image/*" aria-label={td("fields.changePhoto")} onChange={(event) => {
                          handleAvatarSelect(event.target.files?.[0]);
                          event.currentTarget.value = "";
                        }} />
                      </>}
                    </Box>
                    <Typography fontWeight={700} textAlign="center">{td("fields.photoLabel")}</Typography>
                    <Typography variant="body2" color="text.secondary" textAlign="center">{td("fields.photoHelper")}</Typography>
                  </Stack>
                  <Box sx={{
                    display: "grid",
                    gridTemplateColumns: { xs: "1fr", sm: isCreate ? "repeat(2, 1fr)" : "1fr" },
                    alignContent: "center",
                    alignItems: "stretch",
                    height: { sm: "100%" },
                    columnGap: 2,
                    rowGap: { sm: isCreate ? 2 : 1 },
                  }}>
                  <InputBasico field="name" label={td("fields.name")} placeholder={td("fields.namePlaceholder")} required={!isView} disabled={isView} />
                  <Controller name="role" control={methods.control} render={({ field, fieldState }) => (
                    <FormControl fullWidth disabled={isView} error={!!fieldState.error} required={!isView}>
                    <InputLabel>{td("fields.role")}</InputLabel>
                    <Select {...field} label={td("fields.role")} value={field.value ?? "funcionario"} onChange={(event) => {
                      const nextRole = event.target.value as RoleType;
                      field.onChange(nextRole);
                      const empty = defaults(null);
                      if (nextRole !== "advogado") {
                        methods.setValue("advogado", empty.advogado, { shouldDirty: true });
                        methods.clearErrors("advogado");
                      }
                      if (nextRole !== "funcionario") {
                        methods.setValue("funcionario", empty.funcionario, { shouldDirty: true });
                        methods.clearErrors("funcionario");
                      }
                    }}>
                      <MenuItem value="admin">{td("roles.admin")}</MenuItem>
                      <MenuItem value="advogado">{td("roles.advogado")}</MenuItem>
                      <MenuItem value="funcionario">{td("roles.funcionario")}</MenuItem>
                    </Select>
                    {fieldState.error && <FormHelperText>{fieldState.error.message}</FormHelperText>}
                    </FormControl>
                  )} />
                  <InputBasico field="email" label={td("fields.email")} placeholder={td("fields.emailPlaceholder")} type="email" required={!isView} disabled={isView} />
                  {isCreate && <Controller name="cpf" control={methods.control} render={({ field, fieldState }) => (
                    <TextField {...field} fullWidth label={td("fields.cpf")} placeholder={td("fields.cpfPlaceholder")} required error={!!fieldState.error} helperText={fieldState.error?.message} inputProps={{ maxLength: 14 }} onChange={(event) => field.onChange(formatCpf(event.target.value))} />
                  )} />}
                  {!isCreate && <TextField fullWidth label={td("fields.cpf")} value={formatCpf(user?.cpf ?? "")} disabled />}
                  {isCreate && <Controller name="modo_senha" control={methods.control} render={({ field, fieldState }) => (
                    <FormControl sx={{ gridColumn: "1 / -1" }} error={!!fieldState.error}>
                      <FormLabel>{tf("passwordMode.label")}</FormLabel>
                      <RadioGroup row value={field.value ?? "convite"} onChange={(event) => {
                        field.onChange(event.target.value);
                        if (event.target.value !== "definir") {
                          methods.setValue("password", "");
                          methods.setValue("password_confirmation", "");
                          methods.clearErrors(["password", "password_confirmation"]);
                        }
                      }}>
                        <FormControlLabel value="convite" control={<Radio />} label={tf("passwordMode.invite")} />
                        <FormControlLabel value="definir" control={<Radio />} label={tf("passwordMode.define")} />
                      </RadioGroup>
                      <FormHelperText>{fieldState.error?.message ?? (field.value === "definir" ? tf("passwordMode.defineHelp") : tf("passwordMode.inviteHelp"))}</FormHelperText>
                    </FormControl>
                  )} />}
                  {isCreate && passwordMode === "definir" && <>
                    <Controller name="password" control={methods.control} render={({ field, fieldState }) => (
                      <TextField {...field} value={field.value ?? ""} fullWidth required type={visiblePasswords.password ? "text" : "password"} autoComplete="new-password" label={td("fields.password")} placeholder={td("fields.passwordPlaceholder")} error={!!fieldState.error} helperText={fieldState.error?.message} InputProps={{ endAdornment: <PasswordVisibilityAdornment visible={visiblePasswords.password} onToggle={() => setVisiblePasswords((prev) => ({ ...prev, password: !prev.password }))} showLabel={td("fields.showPassword")} hideLabel={td("fields.hidePassword")} /> }} />
                    )} />
                    <Controller name="password_confirmation" control={methods.control} render={({ field, fieldState }) => (
                      <TextField {...field} value={field.value ?? ""} fullWidth required type={visiblePasswords.confirmation ? "text" : "password"} autoComplete="new-password" label={td("fields.confirmPassword")} placeholder={td("fields.confirmPasswordPlaceholder")} error={!!fieldState.error} helperText={fieldState.error?.message} InputProps={{ endAdornment: <PasswordVisibilityAdornment visible={visiblePasswords.confirmation} onToggle={() => setVisiblePasswords((prev) => ({ ...prev, confirmation: !prev.confirmation }))} showLabel={td("fields.showPassword")} hideLabel={td("fields.hidePassword")} /> }} />
                    )} />
                  </>}
                  {!isCreate && user && <InviteStatus user={user} canResend={canEditUser && !isView} />}
                  </Box>
                </Box>
                </Box>
              </Paper>

              {role === "admin" && (
                <Paper elevation={0} sx={{ borderRadius: "20px", border: `1px solid ${theme.palette.divider}`, p: { xs: 2, md: 3 } }}>
                  <Typography fontWeight={700} mb={2}>{tf("sections.contact")}</Typography>
                  <Controller name="celular" control={methods.control} render={({ field, fieldState }) => <TextField {...field} fullWidth value={formatTelefone(field.value ?? "")} label={td("fields.mobile")} placeholder={td("fields.mobilePlaceholder")} disabled={isView} error={!!fieldState.error} helperText={fieldState.error?.message ?? td("fields.adminMobileHelp")} onChange={(event) => field.onChange(formatTelefone(event.target.value))} />} />
                </Paper>
              )}

              {(role === "advogado" || role === "funcionario") && (
                <Paper elevation={0} sx={{ borderRadius: "20px", border: `1px solid ${theme.palette.divider}`, p: { xs: 2, md: 3 } }}>
                  <Typography fontWeight={700} mb={2}>{tf("sections.profile")}</Typography>
                  <Stack spacing={2}>
                    {role === "funcionario" && <>
                      <Controller name="funcionario.celular" control={methods.control} render={({ field, fieldState }) => <TextField {...field} value={formatTelefone(field.value ?? "")} label={td("fields.mobile")} placeholder={td("fields.mobilePlaceholder")} disabled={isView} error={!!fieldState.error} helperText={fieldState.error?.message} onChange={(event) => field.onChange(formatTelefone(event.target.value))} />} />
                      <Controller name="funcionario.data_nascimento" control={methods.control} render={({ field, fieldState }) => <LocalizedDatePicker value={field.value} onChange={field.onChange} onBlur={field.onBlur} label={td("fields.birthDate")} disabled={isView} error={!!fieldState.error} helperText={fieldState.error?.message} />} />
                      <InputBasico field="funcionario.resumo_pessoal" label={td("fields.personalSummary")} placeholder={td("fields.personalSummaryPlaceholder")} multiline rows={3} disabled={isView} />
                    </>}
                    {role === "advogado" && <>
                      <Controller name="advogado.celular" control={methods.control} render={({ field, fieldState }) => <TextField {...field} value={formatTelefone(field.value ?? "")} label={td("fields.mobile")} placeholder={td("fields.mobilePlaceholder")} disabled={isView} error={!!fieldState.error} helperText={fieldState.error?.message} onChange={(event) => field.onChange(formatTelefone(event.target.value))} />} />
                      <Controller name="advogado.data_nascimento" control={methods.control} render={({ field, fieldState }) => <LocalizedDatePicker value={field.value} onChange={field.onChange} onBlur={field.onBlur} label={td("fields.birthDate")} disabled={isView} error={!!fieldState.error} helperText={fieldState.error?.message} />} />
                      <Box sx={{ display: "grid", gridTemplateColumns: { xs: "1fr", sm: "2fr 1fr" }, gap: 2 }}>
                        <InputBasico field="advogado.oab_numero" label={td("fields.oabNumber")} placeholder={td("fields.oabNumberPlaceholder")} disabled={isView} />
                        <Controller name="advogado.oab_uf" control={methods.control} render={({ field, fieldState }) => <FormControl fullWidth disabled={isView} error={!!fieldState.error}>
                          <InputLabel>{td("fields.oabUf")}</InputLabel><Select {...field} value={field.value ?? ""} label={td("fields.oabUf")}>
                            <MenuItem value=""><em>{td("fields.oabUfPlaceholder")}</em></MenuItem>
                            {UF_SIGLAS.map((uf) => <MenuItem key={uf} value={uf}>{uf}</MenuItem>)}
                          </Select>
                        </FormControl>} />
                      </Box>
                      <Controller name="advogado.categorias" control={methods.control} render={({ field }) => {
                        const selectedIds = Array.isArray(field.value) ? field.value : [];
                        const selected = categorias.filter((category) => selectedIds.includes(category.id));
                        return <Autocomplete multiple options={categorias} value={selected} disabled={isView} getOptionLabel={(option) => {
                          const key = categoriaNomeParaChave[option.nome];
                          return key ? tp(key) : option.nome;
                        }} isOptionEqualToValue={(option, value) => option.id === value.id} onChange={(_, value) => field.onChange(value.map((category) => category.id))} renderInput={(params) => <TextField {...params} label={td("fields.specialties")} placeholder={td("fields.specialtiesPlaceholder")} />} />;
                      }} />
                      <InputBasico field="advogado.resumo_pessoal" label={td("fields.personalSummary")} placeholder={td("fields.personalSummaryPlaceholder")} multiline rows={3} disabled={isView} />
                    </>}
                  </Stack>
                </Paper>
              )}

              {(roleFieldsEnabled || (isAdminRole && canManagePermissions)) && (
                <Paper elevation={0} sx={{ borderRadius: "20px", border: `1px solid ${theme.palette.divider}`, p: { xs: 2, md: 3 } }}>
                  <Stack direction={{ xs: "column", sm: "row" }} alignItems={{ xs: "stretch", sm: "center" }} justifyContent="space-between" gap={2}>
                    <Box>
                      <Typography fontWeight={700}>{isAdminRole ? tf("permissions.adminTitle") : tf("sections.access")}</Typography>
                      <Typography variant="body2" color="text.secondary">{isAdminRole ? tf("permissions.adminDescription") : tf("sections.accessDescription")}</Typography>
                      {rolePermissions.length > 0 && <>
                        <Typography variant="caption" color="text.secondary" display="block" mt={1.5}>{tf("permissions.roleSection")}</Typography>
                        <Stack direction="row" flexWrap="wrap" gap={0.75} mt={0.5}>
                          {rolePermissions.map((permission) => <Chip key={permission} size="small" variant="outlined" label={permissionLabel(permissionCatalog, permission)} />)}
                        </Stack>
                      </>}
                      {!isAdminRole && <>
                      <Typography variant="caption" color="text.secondary" display="block" mt={1.5}>{tf("permissions.extraSection")}</Typography>
                      <Stack direction="row" flexWrap="wrap" gap={0.75} mt={0.5}>
                        {extraPermissions.length ? extraPermissions.map((permission) => <Chip key={permission} size="small" color="primary" label={permissionLabel(permissionCatalog, permission)} />) : <Typography variant="body2" color="text.secondary">{tf("permissions.none")}</Typography>}
                      </Stack>
                      </>}
                      {rolePermissionsFailed && <Typography variant="body2" color="error" mt={1}>{tf("errors.rolePermissions")}</Typography>}
                    </Box>
                    {!isView && canManagePermissions && <Button variant="outlined" sx={{ flexShrink: 0 }} disabled={!!permissionRole && !rolePermissionsLoaded} startIcon={<Icon icon="mdi:shield-key-outline" />} onClick={() => { setPermissionModalKey((key) => key + 1); setPermissionModalOpen(true); }}>{isAdminRole ? tf("permissions.view") : tf("permissions.open")}</Button>}
                  </Stack>
                </Paper>
              )}

              {!isView && <Stack direction="row" justifyContent="flex-end" spacing={1.5}>
                <Button variant="outlined" onClick={() => router.push("/users")}>{tf("actions.cancel")}</Button>
                <Button type="submit" variant="contained" disabled={saving}>{saving ? tf("actions.saving") : tf("actions.save")}</Button>
              </Stack>}
              {isView && <Stack direction="row" justifyContent="flex-end" spacing={1.5}>
                <Button variant="outlined" onClick={() => router.push("/users")}>{tf("actions.back")}</Button>
                {canEditUser && <Button variant="contained" onClick={() => router.push(`/users/${userId}/edit`)}>{tf("actions.edit")}</Button>}
              </Stack>}
            </Box>
          </FormProvider>
        </Container>
      </Box>

      {canManagePermissions && <ExtraPermissionsModal
        key={permissionModalKey}
        open={permissionModalOpen}
        catalog={permissionCatalog}
        selected={permissions}
        rolePermissions={rolePermissions}
        adminRole={isAdminRole}
        onClose={() => setPermissionModalOpen(false)}
        onSave={(selected) => {
          methods.setValue("permissions", selected, { shouldDirty: true });
          setPermissionModalOpen(false);
        }}
      />}
    </Box>
  );
}

function firstErrorMessage(errors: unknown): string | undefined {
  if (!errors || typeof errors !== "object") return undefined;
  const { message } = errors as { message?: unknown };
  if (typeof message === "string" && message) return message;
  for (const value of Object.values(errors)) {
    if (value && typeof value === "object" && !(value instanceof Element)) {
      const found = firstErrorMessage(value);
      if (found) return found;
    }
  }
  return undefined;
}

function defaults(user: UserType | null): Partial<CreateUserPayload | UpdateUserPayload> {
  const profileColor = PROFILE_COLORS.find((color) => color === user?.cor_perfil) ?? PROFILE_COLORS[0];
  return {
    role: user?.roles?.[0] ?? "funcionario",
    name: user?.name ?? "",
    email: user?.email ?? "",
    cpf: user?.cpf ?? "",
    celular: user?.celular ?? "",
    cor_perfil: profileColor,
    ...(user ? {} : { modo_senha: "convite" as const, password: "", password_confirmation: "" }),
    permissions: user?.permissions_extras ?? [],
    funcionario: {
      celular: user?.funcionario?.celular ?? "",
      data_nascimento: user?.funcionario?.data_nascimento ?? "",
      resumo_pessoal: user?.funcionario?.resumo_pessoal ?? "",
    },
    advogado: {
      data_nascimento: user?.advogado?.data_nascimento ?? "",
      celular: user?.advogado?.celular ?? "",
      oab_numero: user?.advogado?.oab_numero ?? "",
      oab_uf: user?.advogado?.oab_uf ?? "",
      categorias: user?.advogado?.categorias?.map((category) => category.id) ?? [],
      resumo_pessoal: user?.advogado?.resumo_pessoal ?? "",
    },
  };
}

function permissionLabel(catalog: PermissionCatalogEntry[], name: string): string {
  const permission = catalog.find((entry) => entry.name === name);
  return permission ? `${permission.group_label} · ${permission.action_label}` : name;
}
