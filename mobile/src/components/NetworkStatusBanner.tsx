import { MaterialCommunityIcons } from "@expo/vector-icons";
import React, { useEffect, useState } from "react";
import { StyleSheet, Text, TouchableOpacity, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import {
  clearNetworkIssue,
  getNetworkIssue,
  subscribeNetworkIssue,
  type NetworkIssue,
} from "../api/http";

export default function NetworkStatusBanner({ visible }: { visible: boolean }) {
  const insets = useSafeAreaInsets();
  const [issue, setIssue] = useState<NetworkIssue>(getNetworkIssue());

  useEffect(() => {
    setIssue(getNetworkIssue());
    return subscribeNetworkIssue((next) => {
      setIssue(next);
    });
  }, []);

  if (!visible || !issue) return null;

  const isServer = issue.kind === "server";
  const bg = isServer ? "#DC2626" : "#D97706";
  const icon = isServer
    ? "server-network-off"
    : issue.kind === "timeout"
      ? "clock-alert-outline"
      : "wifi-off";

  return (
    <View style={[styles.wrap, { backgroundColor: bg, paddingTop: Math.max(insets.top, 6) + 4 }]}>
      <MaterialCommunityIcons name={icon} size={16} color="#fff" />
      <Text style={styles.text} numberOfLines={2}>
        {issue.message}
      </Text>
      <TouchableOpacity
        onPress={clearNetworkIssue}
        hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}
      >
        <MaterialCommunityIcons name="close" size={16} color="#fff" />
      </TouchableOpacity>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    flexDirection: "row",
    alignItems: "center",
    gap: 8,
    paddingHorizontal: 14,
    paddingBottom: 8,
  },
  text: {
    flex: 1,
    color: "#fff",
    fontSize: 12,
    fontWeight: "700",
  },
});
