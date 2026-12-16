/**
 * Auth Context
 *
 * Global auth state management. Wrap your app with <AuthProvider>
 * and consume with useAuth() hook anywhere in the component tree.
 *
 * State managed:
 *   - user         : logged-in user object (null = not logged in)
 *   - isLoading    : true while checking saved token on startup
 *   - login()      : call with email+password → hits API → stores token
 *   - logout()     : revokes token on server + clears local storage
 */

import React, { createContext, useContext, useEffect, useRef, useState } from "react";

import {
  clearAuthToken,
  clearCachedUser,
  getAuthToken,
  getCachedUser,
  setCachedUser,
} from "./tokenStore";
import {
  loginWithEmailPassword,
  logout as apiLogout,
  fetchMe,
} from "../api/auth";
import { clearCachedDayStatus } from "../api/day";
import { clearNetworkIssue, subscribeUnauthorized } from "../api/http";
import { showAlertModal } from "../context/AlertModalContext";
import { registerForPushNotificationsAsync } from "../services/notificationService";

// ─── Types ─────────────────────────────────────────────────────────────────────

export type AuthUser = {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  employee_id: string | null;
  department: string | null;
  position: string | null;
  is_active: boolean;
  roles: string[];
  permissions: string[];
  profile_image_url?: string | null;
  role_name?: string | null;
  address?: string | null;
  hire_date?: string | null;
};

type AuthState = {
  user: AuthUser | null;
  isLoading: boolean;
  error: string | null;
  login: (email: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
};

// ─── Context ───────────────────────────────────────────────────────────────────

const AuthContext = createContext<AuthState | undefined>(undefined);

// ─── Provider ──────────────────────────────────────────────────────────────────

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [isLoading, setIsLoading] = useState(true); // true on first boot
  const [error, setError] = useState<string | null>(null);
  const handlingUnauthorizedRef = useRef(false);

  /**
   * Handle global 401 Session Expired events from API calls.
   */
  useEffect(() => {
    return subscribeUnauthorized(async () => {
      if (handlingUnauthorizedRef.current) return;
      handlingUnauthorizedRef.current = true;
      try {
        await Promise.allSettled([
          clearAuthToken(),
          clearCachedUser(),
          clearCachedDayStatus(),
        ]);
        setUser(null);
        showAlertModal({
          type: "warning",
          title: "Session Expired",
          message: "Your session has expired. Please log in again.",
        });
      } finally {
        handlingUnauthorizedRef.current = false;
      }
    });
  }, []);

  /**
   * On app boot: check if there is a saved token.
   * - Uses bounded timeouts so slow/offline networks never freeze SplashScreen.
   * - Only clears token on 401/403; falls back to cached user when offline.
   */
  useEffect(() => {
    (async () => {
      const minTimer = new Promise((resolve) => setTimeout(resolve, 1200));
      try {
        const [token] = await Promise.all([getAuthToken(), minTimer]);
        if (token) {
          const data = await fetchMe(); // GET /api/auth/me (8s timeout)
          setUser(data as AuthUser);
          setError(null);
          await setCachedUser(data);
          registerForPushNotificationsAsync().catch(() => {});
        }
      } catch (err: any) {
        const status = err?.status;
        if (status === 401 || status === 403) {
          await Promise.allSettled([
            clearAuthToken(),
            clearCachedUser(),
            clearCachedDayStatus(),
          ]);
          setUser(null);
          if (status === 403 && err?.message) {
            setError(err.message);
          }
        } else {
          // Offline / timeout / 5xx — try cached session so app stays usable
          const cached = await getCachedUser<AuthUser>();
          if (cached) {
            setUser(cached);
          } else {
            setUser(null);
            setError(
              err?.message ??
                "Unable to connect to server. Please check your internet connection.",
            );
          }
        }
      } finally {
        setIsLoading(false);
      }
    })();
  }, []);

  /** Login with email + password. Throws on failure so caller can show error. */
  async function login(email: string, password: string) {
    setError(null);
    try {
      const res = await loginWithEmailPassword(email, password);
      clearNetworkIssue();
      setUser(res.data.user as AuthUser);
      await setCachedUser(res.data.user);
      // Register device for push notifications upon login
      registerForPushNotificationsAsync().catch(() => {});
    } catch (err: any) {
      const msg = err?.message ?? "Login failed. Please try again.";
      setError(msg);
      throw new Error(msg);
    }
  }

  /** Logout: revokes server token + clears local storage. */
  async function logout() {
    try {
      await apiLogout();
    } catch {
      // Even if server call fails, clear local token & caches
    } finally {
      await Promise.allSettled([
        clearAuthToken(),
        clearCachedUser(),
        clearCachedDayStatus(),
      ]);
      clearNetworkIssue();
      setUser(null);
    }
  }

  return (
    <AuthContext.Provider value={{ user, isLoading, error, login, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

// ─── Hook ──────────────────────────────────────────────────────────────────────

/** Access auth state from any component. Must be inside <AuthProvider>. */
export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used inside <AuthProvider>");
  return ctx;
}
