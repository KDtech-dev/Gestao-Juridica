import { Suspense } from "react";
import Acompanhamento from "@/views/Casos/Acompanhamento";

export default function CasosPage() {
  return (
    <Suspense fallback={null}>
      <Acompanhamento />
    </Suspense>
  );
}
