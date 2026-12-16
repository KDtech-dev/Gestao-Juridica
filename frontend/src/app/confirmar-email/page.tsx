import { Suspense } from "react";
import ConfirmarEmailView from "@/views/ConfirmarEmailView";

export default function ConfirmarEmailPage() {
  return (
    <Suspense fallback={null}>
      <ConfirmarEmailView />
    </Suspense>
  );
}
