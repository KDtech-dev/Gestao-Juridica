"use client";

import { useState } from "react";
import {
  Box,
  Checkbox,
  Chip,
  FormControlLabel,
  FormGroup,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import { useTranslations } from "next-intl";
import { BaseModal } from "@/components/modals/BaseModal";
import type { PermissionCatalogEntry } from "@/api/ApiUsers";

type Props = {
  open: boolean;
  catalog: PermissionCatalogEntry[];
  selected: string[];
  rolePermissions: string[];
  adminRole?: boolean;
  onClose: () => void;
  onSave: (permissions: string[]) => void;
};

export default function ExtraPermissionsModal({
  open,
  catalog,
  selected,
  rolePermissions,
  adminRole = false,
  onClose,
  onSave,
}: Props) {
  const t = useTranslations("internal.users.form");
  const tActions = useTranslations("internal.users.dialog.actions");
  const [draft, setDraft] = useState(() =>
    adminRole
      ? []
      : selected.filter((permission) =>
          !rolePermissions.includes(permission)
          && catalog.some((entry) => entry.name === permission && entry.extra_allowed),
        ),
  );
  const [search, setSearch] = useState("");

  const labelFor = (name: string) => {
    const permission = catalog.find((item) => item.name === name);
    return permission
      ? `${permission.group_label} · ${permission.action_label}`
      : name;
  };

  const availableCatalog = adminRole
    ? catalog
    : catalog.filter((permission) => permission.extra_allowed || rolePermissions.includes(permission.name));
  const filteredCatalog = availableCatalog.filter((permission) =>
    [permission.name, permission.group_label, permission.action_label]
      .some((value) => value.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase())),
  );
  const groups = filteredCatalog.reduce<Record<string, PermissionCatalogEntry[]>>(
    (result, permission) => {
      (result[permission.group_label] ??= []).push(permission);
      return result;
    },
    {},
  );

  const togglePermission = (name: string, checked: boolean) => {
    setDraft((current) =>
      checked
        ? current.includes(name) ? current : [...current, name]
        : current.filter((permission) => permission !== name),
    );
  };

  return (
    <BaseModal
      open={open}
      onClose={onClose}
      title={t(adminRole ? "permissions.adminTitle" : "permissions.title")}
      confirmText={t("permissions.save")}
      cancelText={adminRole ? tActions("close") : t("permissions.cancel")}
      hideConfirm={adminRole}
      onSubmit={() => onSave(draft)}
      maxWidth="md"
    >
      <Stack spacing={2}>
        <Typography color="text.secondary">
          {t(adminRole ? "permissions.adminDescription" : "permissions.description")}
        </Typography>
        <TextField
          fullWidth
          label={t("permissions.field")}
          placeholder={t("permissions.placeholder")}
          value={search}
          onChange={(event) => setSearch(event.target.value)}
        />
        {!adminRole && (
          <Typography variant="caption" color="text.secondary">
            {t("permissions.selectedCount", { count: draft.length })}
          </Typography>
        )}
        <Box sx={{ maxHeight: "50vh", overflowY: "auto", pr: 1 }}>
          {Object.entries(groups).length ? (
            <Stack spacing={2}>
              {Object.entries(groups).map(([groupLabel, permissions]) => (
                <Box key={groupLabel}>
                  <Typography variant="subtitle2" fontWeight={700} mb={0.5}>
                    {groupLabel}
                  </Typography>
                  <FormGroup>
                    {permissions.map((permission) => (
                      <FormControlLabel
                        key={permission.name}
                        disabled={adminRole || rolePermissions.includes(permission.name)}
                        control={
                          <Checkbox
                            checked={rolePermissions.includes(permission.name) || draft.includes(permission.name)}
                            onChange={(event) =>
                              togglePermission(permission.name, event.target.checked)
                            }
                          />
                        }
                        label={
                          rolePermissions.includes(permission.name) ? (
                            <Stack direction="row" alignItems="center" gap={1}>
                              <span>{labelFor(permission.name)}</span>
                              <Chip size="small" variant="outlined" label={t("permissions.byRole")} />
                            </Stack>
                          ) : (
                            labelFor(permission.name)
                          )
                        }
                        sx={{ ml: 0, minHeight: 40 }}
                      />
                    ))}
                  </FormGroup>
                </Box>
              ))}
            </Stack>
          ) : (
            <Typography color="text.secondary" py={2}>
              {t("permissions.noResults")}
            </Typography>
          )}
        </Box>
      </Stack>
    </BaseModal>
  );
}
