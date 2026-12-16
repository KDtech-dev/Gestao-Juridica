import { Suspense } from "react";
import CompromissoListView from "@/views/Compromissos";

export default function CompromissosPage() {
  return (
    <Suspense fallback={null}>
      <CompromissoListView />
    </Suspense>
  );
}
