const authConfig = {
  loginEndpoint: "/auth/login",
  refreshEndpoint: "/auth/refresh",
  logoutEndpoint: "/auth/logout",
  sessionCookieName: "sessao_ativa",
  legacyStorageKeys: ["authToken", "userData"],
};

export default authConfig;
