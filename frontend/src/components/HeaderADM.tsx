"use client";

import { useTranslations } from "next-intl";
import {
  Badge,
  Box,
  IconButton,
  Skeleton,
  Stack,
  Tooltip,
  useMediaQuery,
} from "@mui/material";
import { Icon } from "@/components/AppIcon";
import {
  useMemo,
  useState,
  type MouseEvent,
} from "react";
import { useNotifications } from "@/context/NotificationsContext";
import { useTheme } from "@mui/material/styles";
import Link from "next/link";
import { useAuth } from "@/hooks/useAuth";
import MenuNotificacoes, {
  type Notificacao,
} from "@/components/MenuNotificações";
import UserDropdown from "@/components/Userdropdown";
import { logoSrc } from "@/configs/branding";

type Props = {
  showMenuButton?: boolean;
};

export function HeaderDashboard({ showMenuButton = true }: Props) {
  const tu = useTranslations("common.ui");
  const [anchorEl, setAnchorEl] = useState<null | HTMLElement>(null);
  const theme = useTheme();
  const isMobile = useMediaQuery(theme.breakpoints.down("md"));
  const isDark = theme.palette.mode === "dark";
  const {
    menuNotifications,
    menuUnreadCount,
    markAllAsRead,
    clearMenu,
    markAsRead,
  } = useNotifications();
  const { user, loading } = useAuth();
  const handleCloseNotifications = () => setAnchorEl(null);
  const notificacoes = useMemo<Notificacao[]>(
    () =>
      menuNotifications.map((notification) => ({
        id: notification.id,
        titulo: notification.title,
        descricao: notification.description,
        lida: notification.read,
        tipo: notification.type,
      })),
    [menuNotifications],
  );

  if (loading) {
    return (
      <Box
        sx={{
          height: 80,
          bgcolor: "background.paper",
          borderBottom: "1px solid",
          borderColor: "divider",
          px: { xs: 2, md: 4 },
          display: "flex",
          alignItems: "center",
          justifyContent: "space-between",
          gap: 2,
        }}
      >
        <Box />
        <Box sx={{ flex: 1, minWidth: 0 }} />
        <Stack direction="row" alignItems="center" spacing={1.2}>
          <Skeleton variant="circular" width={36} height={36} />
        </Stack>
      </Box>
    );
  }

  if (!user) return null;

  const handleOpenNotifications = (event: MouseEvent<HTMLElement>) =>
    setAnchorEl(event.currentTarget);
  const handleOpenSidebar = () => {
    window.dispatchEvent(new CustomEvent("dashboard-sidebar:open"));
  };

  return (
    <Box
      sx={{
        minHeight: { xs: 64, md: 80 },
        bgcolor: "background.paper",
        borderBottom: "1px solid",
        borderColor: "divider",
        px: { xs: 1.5, sm: 2, md: 4 },
        py: { xs: 1, md: 0 },
        display: "flex",
        alignItems: "center",
        justifyContent: "space-between",
        flexWrap: { xs: "wrap", md: "nowrap" },
        gap: { xs: 1, md: 2 },
      }}
    >
      {isMobile && showMenuButton && (
        <Tooltip title={tu("openMenu")}>
          <IconButton
            aria-label={tu("openSideMenu")}
            onClick={handleOpenSidebar}
            sx={{
              color: "text.primary",
              border: "1px solid",
              borderColor: "divider",
              bgcolor: "background.paper",
              width: 40,
              height: 40,
              flexShrink: 0,
            }}
          >
            <Icon icon="mdi:menu" width={22} />
          </IconButton>
        </Tooltip>
      )}

      <Box
        component={Link}
        href="/"
        aria-label="MCA ADVOGADOS"
        sx={{
          display: { xs: "flex", md: "none" },
          alignItems: "center",
          flexShrink: 0,
        }}
      >
        <Box
          component="img"
          src={logoSrc}
          alt="MCA ADVOGADOS"
          sx={{
            width: 40,
            height: 40,
            borderRadius: "9px",
            objectFit: "contain",
            filter: "drop-shadow(0 8px 16px rgba(0,0,0,0.28))",
          }}
        />
      </Box>

      <Box
        sx={{ flex: 1, minWidth: 0, display: { xs: "none", md: "block" } }}
      />

      <Box
        sx={{
          display: "flex",
          alignItems: "center",
          gap: 0.9,
          flexShrink: 0,
          ml: "auto",
        }}
      >
        <Box
          sx={{
            position: "relative",
            display: "grid",
            placeItems: "center",
          }}
        >
          <IconButton aria-label={tu("notifications")}
            sx={{ color: "text.secondary", p: 0.45 }}
            onClick={handleOpenNotifications}
          >
            <Badge
              color="error"
              variant={menuUnreadCount > 0 ? "dot" : "standard"}
              overlap="circular"
            >
              <Icon icon="mdi:bell-outline" width={19} />
            </Badge>
          </IconButton>
        </Box>

        <Box
          sx={{
            width: 1,
            height: 28,
            bgcolor: "divider",
            mx: 0.2,
          }}
        />

        <UserDropdown />
      </Box>
      <MenuNotificacoes
        elementoAncora={anchorEl}
        aberto={Boolean(anchorEl)}
        temaEscuro={isDark}
        notificacoes={notificacoes}
        aoFechar={handleCloseNotifications}
        aoMarcarTodasComoLidas={markAllAsRead}
        aoLimparTodas={clearMenu}
        aoMarcarComoLida={markAsRead}
      />
    </Box>
  );
}
