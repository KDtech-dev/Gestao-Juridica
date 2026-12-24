import { NextResponse } from "next/server";
import type { NextRequest } from "next/server";
import { contentSecurityPolicy } from "@/configs/contentSecurityPolicy";

const validLanguages = ["pt", "en", "es"];

export function proxy(request: NextRequest) {
  const locale = request.cookies.get("idioma")?.value;
  const validLocale = locale && validLanguages.includes(locale) ? locale : "pt";
  const nonce = Buffer.from(crypto.randomUUID()).toString("base64");
  const policy = contentSecurityPolicy(nonce);

  const requestHeaders = new Headers(request.headers);
  requestHeaders.set("x-locale", validLocale);
  requestHeaders.set("x-nonce", nonce);
  requestHeaders.set("Content-Security-Policy", policy);

  const response = NextResponse.next({ request: { headers: requestHeaders } });
  response.headers.set("x-locale", validLocale);
  response.headers.set("Content-Security-Policy", policy);
  return response;
}

export const config = {
  matcher: ["/((?!api/|storage/|sanctum/|_next/static|_next/image|favicon.ico).*)"],
};
