import React, { useEffect } from "react";
import { NavigationContainer } from "@react-navigation/native";
import { StatusBar } from "expo-status-bar";
import { SafeAreaProvider } from "react-native-safe-area-context";
import * as Notifications from "expo-notifications";

import { AuthProvider } from "./src/auth/AuthContext";
import { AlertModalProvider } from "./src/context/AlertModalContext";
import RootNavigator from "./src/navigation/RootNavigator";
import { navigationRef, navigateToNotificationTarget } from "./src/navigation/navigationRef";
import { fetchUnreadCount } from "./src/api/notifications";
import { LocationTrackingService } from "./src/services/LocationTrackingService";
import { getAuthToken } from "./src/auth/tokenStore";

/**
 * App Entry Point
 *
 * Wraps the entire app with:
 *   <AuthProvider>        – provides global auth state (user, login, logout)
 *   <NavigationContainer> – with global navigationRef for deep-linking
 */
export default function App() {
  useEffect(() => {
    // 1. Initial badge sync
    fetchUnreadCount().catch(() => {});

    // 2. Foreground notification listener
    const notificationSubscription = Notifications.addNotificationReceivedListener(
      (notification) => {
        console.log("[Notification Received]:", notification?.request?.content?.title);
        // Sync unread badge count
        fetchUnreadCount().catch(() => {});
      }
    );

    // 3. User tapped on a notification in system tray (App in background or foreground)
    const responseSubscription = Notifications.addNotificationResponseReceivedListener(
      (response) => {
        const data = response?.notification?.request?.content?.data;
        console.log("[Notification Tapped]:", data);
        const screen = data?.screen;
        if (screen && typeof screen === "string") {
          // Slight delay to ensure navigation container is ready
          setTimeout(() => {
            navigateToNotificationTarget(screen);
          }, 300);
        }
      }
    );

    // 4. Check if app was opened directly from a notification (Cold start)
    Notifications.getLastNotificationResponseAsync().then((response) => {
      if (response) {
        const screen = response.notification?.request?.content?.data?.screen;
        if (screen && typeof screen === "string") {
          setTimeout(() => {
            navigateToNotificationTarget(screen);
          }, 600);
        }
      }
    }).catch(() => {});

    // 🔥 5. Auto-resume location tracking if Day Start is active
    // CRITICAL: Check backend API, not just local storage (survives logout/login)
    LocationTrackingService.isTrackingActive().then(async (isActive) => {
      if (isActive) {
        console.log("🔄 [App] Auto-resuming location tracking (local flag found)");
        LocationTrackingService.startTracking().catch((error) => {
          console.error("[App] Failed to auto-resume tracking:", error);
        });
      } else {
        // Check backend API if user has active Day Start
        try {
          const token = await getAuthToken();
          if (!token) return; // Not logged in
          
          const response = await fetch(`${process.env.EXPO_PUBLIC_API_URL}/day/status`, {
            headers: {
              'Accept': 'application/json',
              'Authorization': `Bearer ${token}`,
            },
          });
          const data = await response.json();
          
          if (data.success && data.day_start && !data.day_end) {
            // Day Start is active in backend but local flag missing (e.g. after logout/login)
            console.log("🔄 [App] Day Start active in backend - restarting tracking");
            await LocationTrackingService.startTracking();
          }
        } catch (error) {
          console.error("[App] Failed to check Day Start status:", error);
        }
      }
    }).catch(() => {});

    // 🔥 6. Periodic location upload - Added for live location tracking
    const locationUploadInterval = setInterval(async () => {
      try {
        await LocationTrackingService.uploadQueue();
      } catch (error) {
        console.error("[Periodic Upload] Failed:", error);
      }
    }, 5 * 60 * 1000); // Every 5 minutes

    return () => {
      notificationSubscription.remove();
      responseSubscription.remove();
      clearInterval(locationUploadInterval);
    };
  }, []);

  return (
    <SafeAreaProvider>
      <AuthProvider>
        <AlertModalProvider>
          <NavigationContainer ref={navigationRef}>
            <RootNavigator />
            <StatusBar style="auto" />
          </NavigationContainer>
        </AlertModalProvider>
      </AuthProvider>
    </SafeAreaProvider>
  );
}
