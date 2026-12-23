import { z } from "zod";

export const strongPassword = (min: string, complexity: string) =>
  z
    .string()
    .min(8, min)
    .regex(/[A-Za-z]/, complexity)
    .regex(/\d/, complexity);
