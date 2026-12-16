import { ForgotPasswordResponse } from "@/@core/types";

import { getAxios } from "@/configs/axios";

type DefinirSenhaPayload = {
  token: string;
  password: string;
  password_confirmation: string;
};

const definirSenha = async (
  payload: DefinirSenhaPayload,
): Promise<ForgotPasswordResponse> => {
  const response = await getAxios().post<ForgotPasswordResponse>(
    "/auth/definir-senha",
    payload,
  );

  return response.data;
};

const confirmarEmail = async (
  token: string,
): Promise<ForgotPasswordResponse> => {
  const response = await getAxios().post<ForgotPasswordResponse>(
    "/auth/confirmar-email",
    { token },
  );

  return response.data;
};

export { definirSenha, confirmarEmail };
