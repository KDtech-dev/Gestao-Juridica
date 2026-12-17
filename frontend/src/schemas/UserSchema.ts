import { z } from "zod";
import type { useTranslations } from "next-intl";
import { PROFILE_COLORS } from "@/constants/profileColors";
import { isValidApiDate } from "@/@core/format";
import { isValidCpf } from "@/utils/documentos";

type TFunction = ReturnType<typeof useTranslations>;

const onlyNumbers = (value: string = "") => value.replace(/\D/g, "");

const passwordRules = (t: TFunction) =>
  z
    .string()
    .min(1, t("password.required"))
    .min(8, t("password.min"))
    .regex(/[A-Za-z]/, t("password.complexity"))
    .regex(/\d/, t("password.complexity"));

export const UF_SIGLAS = [
  "AC",
  "AL",
  "AP",
  "AM",
  "BA",
  "CE",
  "DF",
  "ES",
  "GO",
  "MA",
  "MT",
  "MS",
  "MG",
  "PA",
  "PB",
  "PR",
  "PE",
  "PI",
  "RJ",
  "RN",
  "RS",
  "RO",
  "RR",
  "SC",
  "SP",
  "SE",
  "TO",
] as const;

const isUfSigla = (value: string): value is (typeof UF_SIGLAS)[number] =>
  (UF_SIGLAS as readonly string[]).includes(value);

const OAB_REGEX = /^\d{1,6}[ABD]?$/;

const celularValido = (valor: string) => valor.length === 0 || valor.length === 10 || valor.length === 11;

const createCelularSchema = (t: TFunction) =>
  z
    .string()
    .transform((val) => onlyNumbers(val))
    .refine(celularValido, { message: t("celular.size") })
    .optional()
    .nullable();

const checkCelularDoAdmin = (valor: string | null | undefined, ctx: z.RefinementCtx, t: TFunction) => {
  if (!celularValido(onlyNumbers(valor ?? ""))) {
    ctx.addIssue({ code: "custom", message: t("celular.size"), path: ["celular"] });
  }
};

const celularDoAdmin = (role: string | undefined, valor: string | null | undefined) =>
  role === "admin" ? onlyNumbers(valor ?? "") || null : undefined;

const sexoEnum = z.enum([
  "masculino",
  "feminino",
  "outro",
  "prefiro_nao_dizer",
]);
const roleEnum = z.enum(["funcionario", "advogado", "admin"]);
export const PASSWORD_MODES = ["convite", "definir"] as const;

const createEnderecoSchema = (t: TFunction) =>
  z.object({
    logradouro: z
      .string()
      .min(1, t("logradouro.required"))
      .max(255, t("logradouro.max")),
    numero: z.string().min(1, t("numero.required")).max(20, t("numero.max")),
    complemento: z
      .string()
      .max(100, t("complemento.max"))
      .optional()
      .nullable(),
    bairro: z.string().min(1, t("bairro.required")).max(100, t("bairro.max")),
    cidade: z.string().min(1, t("cidade.required")).max(100, t("cidade.max")),
    uf: z.string().length(2, t("uf.size")),
    cep: z.string().length(8, t("cep.size")),
  });

const createFuncionarioSchema = (t: TFunction) =>
  z.object({
    data_nascimento: z.string().refine((value) => !value || isValidApiDate(value), t("data_nascimento.invalid")).optional().nullable(),
    sexo: sexoEnum.optional().nullable(),
    celular: z
      .string()
      .transform((val) => onlyNumbers(val))
      .refine(
        (val) => val.length === 0 || val.length === 10 || val.length === 11,
        { message: t("celular.size") },
      )
      .optional()
      .nullable(),
    resumo_pessoal: z.string().max(2000, t("resumo.max")).optional().nullable(),
    foto_perfil: z
      .instanceof(File, { message: t("foto_perfil.image") })
      .optional()
      .nullable(),
  });

const createAdvogadoSchema = (t: TFunction) =>
  z.object({
    data_nascimento: z.string().refine((value) => !value || isValidApiDate(value), t("data_nascimento.invalid")).optional().nullable(),
    sexo: sexoEnum.optional().nullable(),
    celular: z
      .string()
      .transform((val) => onlyNumbers(val))
      .refine(
        (val) => val.length === 0 || val.length === 10 || val.length === 11,
        { message: t("celular.size") },
      )
      .optional()
      .nullable(),
    resumo_pessoal: z.string().max(2000, t("resumo.max")).optional().nullable(),
    foto_perfil: z
      .instanceof(File, { message: t("foto_perfil.image") })
      .optional()
      .nullable(),
    oab_numero: z
      .string()
      .transform((val) => val.toUpperCase().trim())
      .refine((val) => !val || OAB_REGEX.test(val), {
        message: t("oab_numero.invalid"),
      })
      .optional()
      .nullable(),
    oab_uf: z
      .string()
      .transform((val) => val.toUpperCase().trim())
      .refine(
        (val) => !val || (val.length === 2 && isUfSigla(val)),
        { message: t("oab_uf.invalid") },
      )
      .optional()
      .nullable(),
    categorias: z
      .array(z.union([z.string(), z.number()]))
      .optional()
      .nullable(),
  });

export const createUserBaseSchema = (t: TFunction) =>
  z.object({
    name: z.string().min(1, t("name.required")).max(255, t("name.max")),
    email: z.string().min(1, t("email.required")).email(t("email.invalid")),
    cpf: z
      .string()
      .transform((val) => onlyNumbers(val))
      .refine((val) => val.length === 11, t("cpf.size"))
      .refine((val) => val.length !== 11 || isValidCpf(val), t("cpf.invalid")),
    role: z.enum(roleEnum.options, { message: t("role.in") }),
    celular: createCelularSchema(t),
    cor_perfil: z.enum(PROFILE_COLORS, { message: t("cor_perfil.in") }),
    modo_senha: z.enum(PASSWORD_MODES, { message: t("modo_senha.in") }),
    password: z.string().optional(),
    password_confirmation: z.string().optional(),
    permissions: z.array(z.string()).optional(),
    endereco: createEnderecoSchema(t).optional(),
    funcionario: createFuncionarioSchema(t).optional(),
    advogado: createAdvogadoSchema(t).optional(),
  });

type RoleBlockKey = "advogado" | "funcionario";

const looseBlock = <S extends z.ZodType>() => z.custom<z.input<S>>(() => true).optional();

const checkRoleBlock = (
  schema: z.ZodType,
  value: unknown,
  key: RoleBlockKey,
  ctx: z.RefinementCtx,
) => {
  const result = schema.safeParse(value ?? {});
  if (result.success) return;
  for (const issue of result.error.issues) {
    ctx.addIssue({ code: "custom", message: issue.message, path: [key, ...issue.path] });
  }
};

export const createUserSchema = (t: TFunction) => {
  const funcionarioSchema = createFuncionarioSchema(t);
  const advogadoSchema = createAdvogadoSchema(t);

  return createUserBaseSchema(t).extend({
    celular: z.string().optional().nullable(),
    funcionario: looseBlock<typeof funcionarioSchema>(),
    advogado: looseBlock<typeof advogadoSchema>(),
  }).superRefine((data, ctx) => {
    if (data.role === "funcionario") checkRoleBlock(funcionarioSchema, data.funcionario, "funcionario", ctx);
    if (data.role === "advogado") checkRoleBlock(advogadoSchema, data.advogado, "advogado", ctx);
    if (data.role === "admin") checkCelularDoAdmin(data.celular, ctx, t);

    if (data.modo_senha === "definir") {
      const password = passwordRules(t).safeParse(data.password ?? "");
      if (!password.success) {
        ctx.addIssue({ code: "custom", message: password.error.issues[0].message, path: ["password"] });
      }
      if (!data.password_confirmation) {
        ctx.addIssue({ code: "custom", message: t("password_confirmation.required"), path: ["password_confirmation"] });
      } else if (data.password_confirmation !== data.password) {
        ctx.addIssue({ code: "custom", message: t("password_confirmation.same"), path: ["password_confirmation"] });
      }
    }

    if (data.role === "advogado") {
      const oabNumero = data.advogado?.oab_numero?.trim().toUpperCase();
      const oabUf = data.advogado?.oab_uf?.trim().toUpperCase();

      if (!oabNumero) {
        ctx.addIssue({
          code: "custom",
          message: t("oab_numero.required_if"),
          path: ["advogado", "oab_numero"],
        });
      } else if (!OAB_REGEX.test(oabNumero)) {
        ctx.addIssue({
          code: "custom",
          message: t("oab_numero.invalid"),
          path: ["advogado", "oab_numero"],
        });
      }

      if (!oabUf) {
        ctx.addIssue({
          code: "custom",
          message: t("oab_uf.required_if"),
          path: ["advogado", "oab_uf"],
        });
      } else if (!isUfSigla(oabUf)) {
        ctx.addIssue({
          code: "custom",
          message: t("oab_uf.invalid"),
          path: ["advogado", "oab_uf"],
        });
      }
    }
  }).transform((data): Omit<typeof data, RoleBlockKey> & {
    funcionario?: z.output<typeof funcionarioSchema>;
    advogado?: z.output<typeof advogadoSchema>;
  } => ({
    ...data,
    celular: celularDoAdmin(data.role, data.celular),
    password: data.modo_senha === "definir" ? data.password : undefined,
    password_confirmation: data.modo_senha === "definir" ? data.password_confirmation : undefined,
    funcionario: data.role === "funcionario" ? funcionarioSchema.parse(data.funcionario ?? {}) : undefined,
    advogado: data.role === "advogado" ? advogadoSchema.parse(data.advogado ?? {}) : undefined,
  }));
};

export const updateUserBaseSchema = (t: TFunction) =>
  z.object({
    name: z
      .string()
      .min(1, t("name.required"))
      .max(255, t("name.max"))
      .optional(),
    email: z.string().email(t("email.invalid")).optional(),
    cpf: z
      .string()
      .transform((val) => onlyNumbers(val))
      .refine((val) => !val || val.length === 11, t("cpf.size"))
      .refine((val) => !val || val.length !== 11 || isValidCpf(val), t("cpf.invalid"))
      .optional(),
    role: roleEnum.optional(),
    celular: createCelularSchema(t),
    permissions: z.array(z.string()).optional(),
    cor_perfil: z.enum(PROFILE_COLORS).nullable().optional(),
    endereco: createEnderecoSchema(t).partial().optional().nullable(),
    funcionario: createFuncionarioSchema(t).partial().optional(),
    advogado: createAdvogadoSchema(t).partial().optional(),
  });

export const updateUserSchema = (t: TFunction) => {
  const funcionarioSchema = createFuncionarioSchema(t).partial();
  const advogadoSchema = createAdvogadoSchema(t).partial();

  return updateUserBaseSchema(t).extend({
    celular: z.string().optional().nullable(),
    funcionario: looseBlock<typeof funcionarioSchema>(),
    advogado: looseBlock<typeof advogadoSchema>(),
  }).superRefine((data, ctx) => {
    if (data.role === "funcionario") checkRoleBlock(funcionarioSchema, data.funcionario, "funcionario", ctx);
    if (data.role === "advogado") checkRoleBlock(advogadoSchema, data.advogado, "advogado", ctx);
    if (data.role === "admin") checkCelularDoAdmin(data.celular, ctx, t);

    if (data.role === "advogado") {
      const oabNumero = data.advogado?.oab_numero?.trim().toUpperCase();
      const oabUf = data.advogado?.oab_uf?.trim().toUpperCase();

      if (oabNumero && !OAB_REGEX.test(oabNumero)) {
        ctx.addIssue({
          code: "custom",
          message: t("oab_numero.invalid"),
          path: ["advogado", "oab_numero"],
        });
      }

      if (oabUf && (!isUfSigla(oabUf) || oabUf.length !== 2)) {
        ctx.addIssue({
          code: "custom",
          message: t("oab_uf.invalid"),
          path: ["advogado", "oab_uf"],
        });
      }

      if (oabNumero && !oabUf) {
        ctx.addIssue({
          code: "custom",
          message: t("oab_uf.required_if"),
          path: ["advogado", "oab_uf"],
        });
      }
      if (oabUf && !oabNumero) {
        ctx.addIssue({
          code: "custom",
          message: t("oab_numero.required_if"),
          path: ["advogado", "oab_numero"],
        });
      }
    }
  }).transform((data): Omit<typeof data, RoleBlockKey> & {
    funcionario?: z.output<typeof funcionarioSchema>;
    advogado?: z.output<typeof advogadoSchema>;
  } => ({
    ...data,
    celular: celularDoAdmin(data.role, data.celular),
    funcionario: data.role === "funcionario" ? funcionarioSchema.parse(data.funcionario ?? {}) : undefined,
    advogado: data.role === "advogado" ? advogadoSchema.parse(data.advogado ?? {}) : undefined,
  }));
};

export type CreateUserPayload = z.infer<ReturnType<typeof createUserSchema>>;
export type UpdateUserPayload = z.infer<ReturnType<typeof updateUserSchema>>;
