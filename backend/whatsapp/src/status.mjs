const STATUS_PARA_LARAVEL = new Map([
  [2, 1],
  [3, 2],
  [4, 3],
  [5, 3],
]);

export function statusParaLaravel(statusBaileys) {
  return STATUS_PARA_LARAVEL.get(Number(statusBaileys)) ?? null;
}
