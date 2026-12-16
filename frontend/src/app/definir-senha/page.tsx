import { Suspense } from "react";
import ResetPasswordView from "@/views/ResetPasswordView";

export default function DefinirSenhaPage() {
  return (
    <Suspense fallback={null}>
      <ResetPasswordView mode="invite" />
    </Suspense>
  );
}
