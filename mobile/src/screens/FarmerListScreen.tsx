import { MaterialCommunityIcons, MaterialIcons } from "@expo/vector-icons";
import { useNavigation, useFocusEffect } from "@react-navigation/native";
import type { NativeStackNavigationProp } from "@react-navigation/native-stack";
import { useState, useCallback, useRef } from "react";
import {
  ActivityIndicator,
  Dimensions,
  FlatList,
  Linking,
  Modal,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from "react-native";

import ScreenHeader from "../components/ScreenHeader";
import { getFarmers, type FarmerProfile } from "../api/farmer";
import type { RootStackParamList } from "../navigation/RootNavigator";

type Nav = NativeStackNavigationProp<RootStackParamList, "FarmerList">;

const ACTIONS: {
  label: string;
  icon: keyof typeof MaterialCommunityIcons.glyphMap;
}[] = [
  { label: "Call Farmer", icon: "phone" },
  { label: "Visit Farmer", icon: "map-marker-outline" },
];

export default function FarmerListScreen() {
  const navigation = useNavigation<Nav>();
  const [query, setQuery] = useState("");
  const queryRef = useRef(query);
  queryRef.current = query;

  const [menuFarmer, setMenuFarmer] = useState<FarmerProfile | null>(null);
  const [menuPosition, setMenuPosition] = useState<{ x: number; y: number }>({ x: 0, y: 0 });

  const [farmers, setFarmers] = useState<FarmerProfile[]>([]);
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(true);
  const [totalFarmers, setTotalFarmers] = useState(0);

  const [loading, setLoading] = useState(true);
  const [loadingMore, setLoadingMore] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [searching, setSearching] = useState(false);

  const requestIdRef = useRef(0);
  const isInitialMount = useRef(true);

  const loadFarmers = useCallback(
    async (pageToLoad: number, searchQuery: string, isRefresh = false) => {
      const currentRequestId = ++requestIdRef.current;

      if (pageToLoad === 1) {
        if (!isRefresh) {
          if (searchQuery.trim().length > 0) {
            setSearching(true);
          } else {
            setLoading(true);
          }
        }
      } else {
        setLoadingMore(true);
      }

      try {
        const res = await getFarmers({
          page: pageToLoad,
          per_page: 20,
          search: searchQuery.trim(),
        });

        if (currentRequestId !== requestIdRef.current) return;

        if (res.success && res.data) {
          if (pageToLoad === 1) {
            setFarmers(res.data);
          } else {
            setFarmers((prev) => [...prev, ...res.data]);
          }
          setTotalFarmers(res.pagination.total);
          setHasMore(res.pagination.has_more);
          setPage(pageToLoad);
        }
      } catch (err: any) {
        console.warn("Failed to load farmers:", err);
      } finally {
        if (currentRequestId === requestIdRef.current) {
          setLoading(false);
          setLoadingMore(false);
          setRefreshing(false);
          setSearching(false);
        }
      }
    },
    []
  );

  // Initial load & silent background refresh on refocus
  useFocusEffect(
    useCallback(() => {
      loadFarmers(1, queryRef.current, !isInitialMount.current);
      isInitialMount.current = false;
    }, [loadFarmers])
  );

  // Search debounce
  const searchTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const handleQueryChange = (text: string) => {
    setQuery(text);
    if (searchTimer.current) clearTimeout(searchTimer.current);
    searchTimer.current = setTimeout(() => {
      loadFarmers(1, text, false);
    }, 350);
  };

  const handleClearQuery = () => {
    setQuery("");
    loadFarmers(1, "", false);
  };

  const handleRefresh = () => {
    setRefreshing(true);
    loadFarmers(1, query, true);
  };

  const handleLoadMore = () => {
    if (!loading && !loadingMore && !searching && hasMore) {
      loadFarmers(page + 1, query);
    }
  };

  // Compute total acreage
  const totalAcres = farmers.reduce((sum, f) => sum + (Number(f.total_land_acres) || 0), 0);

  const renderFarmerCard = useCallback(({ item: farmer }: { item: FarmerProfile }) => {
    const districtName = farmer.district?.name || "";
    const areaName = farmer.area?.name || farmer.village || "";

    return (
      <View style={styles.dealerCard}>
        <View style={styles.dealerAccent} />
        <View style={styles.dealerBody}>
          <View style={styles.dealerHeaderRow}>
            <View style={{ flex: 1, paddingRight: 6 }}>
              <Text style={styles.dealerTitle} numberOfLines={2}>
                {farmer.name}
              </Text>

              <View style={styles.badgeRow}>
                {farmer.major_crops ? (
                  <View style={styles.typeBadge}>
                    <MaterialCommunityIcons name="sprout" size={11} color="#059669" />
                    <Text style={styles.typeBadgeText}>{farmer.major_crops}</Text>
                  </View>
                ) : null}

                {farmer.total_land_acres ? (
                  <View style={styles.categoryBadge}>
                    <MaterialCommunityIcons name="tractor" size={11} color="#047857" />
                    <Text style={styles.categoryBadgeText}>
                      {farmer.total_land_acres} Acres
                    </Text>
                  </View>
                ) : null}

                {farmer.latitude && farmer.longitude ? (
                  <View style={styles.gpsBadge}>
                    <MaterialCommunityIcons name="crosshairs-gps" size={10} color="#4338CA" />
                    <Text style={styles.gpsBadgeText}>GPS</Text>
                  </View>
                ) : null}
              </View>
            </View>

            <TouchableOpacity
              style={styles.menuBtn}
              activeOpacity={0.7}
              hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}
              onPress={(e) => {
                const pageY = e.nativeEvent?.pageY || 120;
                const pageX = e.nativeEvent?.pageX || 300;
                setMenuPosition({ x: pageX, y: pageY });
                setMenuFarmer(farmer);
              }}
            >
              <MaterialCommunityIcons
                name="dots-vertical"
                size={18}
                color="#7367F0"
              />
            </TouchableOpacity>
          </View>

          {farmer.mobile ? (
            <View style={styles.dealerRow}>
              <MaterialCommunityIcons name="phone" size={14} color="#7367F0" />
              <Text style={styles.dealerText}>{farmer.mobile}</Text>
            </View>
          ) : null}

          {districtName || areaName ? (
            <View style={styles.dealerRow}>
              <MaterialCommunityIcons name="map-marker-outline" size={14} color="#7367F0" />
              <Text style={styles.locationText} numberOfLines={1}>
                {districtName ? (
                  <>
                    <Text style={styles.locationLabel}>District: </Text>
                    <Text style={styles.locationValue}>{districtName}</Text>
                  </>
                ) : null}
                {districtName && areaName ? (
                  <Text style={styles.locationDivider}>  |  </Text>
                ) : null}
                {areaName ? (
                  <>
                    <Text style={styles.locationLabel}>Area: </Text>
                    <Text style={styles.locationValue}>{areaName}</Text>
                  </>
                ) : null}
              </Text>
            </View>
          ) : null}

          {farmer.father_or_husband_name ? (
            <View style={styles.dealerRow}>
              <MaterialCommunityIcons name="account-outline" size={14} color="#7367F0" />
              <Text style={styles.dealerAddressText} numberOfLines={1}>
                S/O {farmer.father_or_husband_name}
              </Text>
            </View>
          ) : null}
        </View>
      </View>
    );
  }, []);

  const renderHeader = useCallback(
    () => (
      <View style={styles.totalsCard}>
        <View style={styles.totalCol}>
          <Text style={[styles.totalValue, { color: "#f59e0b" }]}>
            {totalFarmers}
          </Text>
          <Text style={[styles.totalLabel, { color: "#f59e0b" }]}>
            Total Farmers
          </Text>
        </View>
        <View style={styles.totalDivider} />
        <View style={styles.totalCol}>
          <Text style={[styles.totalValue, { color: "#10B981" }]}>
            {totalAcres > 0 ? totalAcres.toFixed(1) : "—"}
          </Text>
          <Text style={[styles.totalLabel, { color: "#10B981" }]}>
            Total Acres
          </Text>
        </View>

        <View style={styles.totalProgress}>
          <View style={[styles.progressSeg, { backgroundColor: "#f59e0b" }]} />
          <View style={[styles.progressSeg, { backgroundColor: "#10B981" }]} />
        </View>
      </View>
    ),
    [totalFarmers, totalAcres]
  );

  const renderFooter = () => {
    if (!loadingMore) return null;
    return (
      <View style={styles.footerLoader}>
        <ActivityIndicator size="small" color="#7367F0" />
        <Text style={styles.footerLoaderText}>Loading more farmers...</Text>
      </View>
    );
  };

  const renderEmpty = () => {
    if (loading) {
      return (
        <View style={styles.centerLoading}>
          <ActivityIndicator size="large" color="#7367F0" />
          <Text style={styles.loadingText}>Loading farmers...</Text>
        </View>
      );
    }
    return (
      <Text style={styles.emptyText}>
        {query.trim()
          ? `No farmers found matching "${query.trim()}".`
          : "No farmers registered yet."}
      </Text>
    );
  };

  return (
    <View style={{ flex: 1, backgroundColor: "#F4F4F8" }}>
      <ScreenHeader
        title="Farmer List"
        onBack={() => navigation.goBack()}
      />

      <View style={styles.topSearchWrapper}>
        <View style={styles.searchWrap}>
          <TextInput
            style={styles.searchInput}
            placeholder="Search farmers by name, mobile, area, crop..."
            placeholderTextColor="#8E8E8E"
            value={query}
            onChangeText={handleQueryChange}
            returnKeyType="search"
            autoCapitalize="none"
            autoCorrect={false}
          />
          {searching ? (
            <ActivityIndicator size="small" color="#7367F0" />
          ) : query ? (
            <TouchableOpacity
              onPress={handleClearQuery}
              hitSlop={{ top: 8, bottom: 8, left: 8, right: 8 }}
            >
              <MaterialIcons name="close" size={20} color="#9CA3AF" />
            </TouchableOpacity>
          ) : (
            <MaterialIcons name="search" size={22} color="#7367F0" />
          )}
        </View>
      </View>

      <FlatList
        data={farmers}
        keyExtractor={(item) => String(item.id)}
        renderItem={renderFarmerCard}
        contentContainerStyle={styles.scrollContent}
        keyboardShouldPersistTaps="handled"
        ListHeaderComponent={renderHeader}
        ListEmptyComponent={renderEmpty}
        ListFooterComponent={renderFooter}
        onEndReached={handleLoadMore}
        onEndReachedThreshold={0.5}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={handleRefresh}
            colors={["#7367F0"]}
            tintColor="#7367F0"
          />
        }
        initialNumToRender={10}
        maxToRenderPerBatch={10}
        windowSize={5}
        removeClippedSubviews={true}
      />

      {/* Identical Round Floating Action Button */}
      <TouchableOpacity
        style={styles.fab}
        activeOpacity={0.9}
        onPress={() => navigation.navigate("AddFarmer")}
      >
        <MaterialIcons name="add" size={28} color="#FFFFFF" />
      </TouchableOpacity>

      {/* Action Menu Modal */}
      <FarmerMenuModal
        visible={!!menuFarmer}
        farmer={menuFarmer}
        position={menuPosition}
        onDismiss={() => setMenuFarmer(null)}
        onAction={(action, farmer) => {
          if (action === "Call Farmer" && farmer.mobile) {
            Linking.openURL(`tel:${farmer.mobile}`);
          } else if (action === "Visit Farmer") {
            navigation.navigate("Visit", {
              visitType: "farmer",
              farmerId: farmer.id,
              farmerName: farmer.name,
              farmerMobile: farmer.mobile,
              farmerArea: farmer.area?.name || farmer.village,
              partyId: 0,
              partyName: farmer.name,
              partyMobile: farmer.mobile,
              partyAddress: farmer.village || null,
            });
          }
        }}
      />
    </View>
  );
}

function FarmerMenuModal({
  visible,
  farmer,
  position,
  onDismiss,
  onAction,
}: {
  visible: boolean;
  farmer: FarmerProfile | null;
  position: { x: number; y: number };
  onDismiss: () => void;
  onAction: (action: string, farmer: FarmerProfile) => void;
}) {
  const windowHeight = Dimensions.get("window").height;
  const MENU_HEIGHT = 160;
  const isNearBottom = position.y > windowHeight - MENU_HEIGHT - 60;
  const topPos = isNearBottom
    ? Math.max(50, position.y - MENU_HEIGHT + 10)
    : Math.max(50, Math.min(position.y + 6, windowHeight - MENU_HEIGHT - 20));

  return (
    <Modal visible={visible} animationType="fade" transparent onRequestClose={onDismiss}>
      <TouchableOpacity
        style={styles.menuOverlay}
        activeOpacity={1}
        onPress={onDismiss}
      >
        <View
          style={[
            styles.menuCard,
            {
              top: topPos,
              right: 16,
            },
          ]}
        >
          <ScrollView
            bounces={false}
            showsVerticalScrollIndicator={false}
            style={{ maxHeight: MENU_HEIGHT }}
          >
            {ACTIONS.map((a, idx) => (
              <TouchableOpacity
                key={a.label}
                style={[
                  styles.menuRow,
                  idx < ACTIONS.length - 1 && styles.menuRowBorder,
                ]}
                activeOpacity={0.7}
                onPress={() => {
                  onDismiss();
                  if (farmer) onAction(a.label, farmer);
                }}
              >
                <MaterialCommunityIcons name={a.icon} size={16} color="#7367F0" />
                <Text style={styles.menuText} numberOfLines={1}>{a.label}</Text>
              </TouchableOpacity>
            ))}
          </ScrollView>
        </View>
      </TouchableOpacity>
    </Modal>
  );
}

const styles = StyleSheet.create({
  topSearchWrapper: {
    paddingHorizontal: 14,
    paddingTop: 12,
    backgroundColor: "#F4F4F8",
  },
  scrollContent: {
    paddingHorizontal: 14,
    paddingTop: 4,
    paddingBottom: 130,
  },
  searchWrap: {
    backgroundColor: "#FFFFFF",
    borderRadius: 16,
    borderWidth: 1,
    borderColor: "#7367F0",
    paddingHorizontal: 14,
    height: 50,
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
    marginBottom: 4,
  },
  searchInput: {
    flex: 1,
    fontSize: 15,
    fontWeight: "700",
    color: "#7367F0",
    paddingVertical: 8,
  },
  totalsCard: {
    backgroundColor: "#FFFFFF",
    borderRadius: 16,
    paddingTop: 14,
    paddingBottom: 10,
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
    shadowColor: "#000",
    shadowOpacity: 0.08,
    shadowRadius: 12,
    elevation: 6,
    overflow: "hidden",
    marginBottom: 12,
  },
  totalCol: {
    flex: 1,
    alignItems: "center",
    paddingHorizontal: 4,
  },
  totalValue: {
    fontWeight: "900",
    fontSize: 18,
  },
  totalLabel: {
    marginTop: 2,
    fontWeight: "800",
    fontSize: 11,
  },
  totalDivider: {
    width: 1,
    alignSelf: "stretch",
    backgroundColor: "#EDEDED",
  },
  totalProgress: {
    position: "absolute",
    left: 0,
    right: 0,
    bottom: 0,
    height: 4,
    flexDirection: "row",
  },
  progressSeg: {
    flex: 1,
  },
  dealerCard: {
    backgroundColor: "#FFFFFF",
    borderRadius: 14,
    overflow: "hidden",
    flexDirection: "row",
    marginBottom: 12,
    shadowColor: "#000",
    shadowOpacity: 0.06,
    shadowRadius: 10,
    elevation: 4,
  },
  dealerAccent: {
    width: 6,
    backgroundColor: "#059669",
  },
  dealerBody: {
    flex: 1,
    padding: 12,
  },
  dealerHeaderRow: {
    flexDirection: "row",
    alignItems: "flex-start",
    justifyContent: "space-between",
    marginBottom: 8,
  },
  dealerTitle: {
    flex: 1,
    fontWeight: "900",
    fontSize: 13.5,
    color: "#111827",
    paddingRight: 8,
    lineHeight: 18,
  },
  badgeRow: {
    flexDirection: "row",
    alignItems: "center",
    flexWrap: "wrap",
    gap: 6,
    marginTop: 4,
  },
  typeBadge: {
    flexDirection: "row",
    alignItems: "center",
    backgroundColor: "#ECFDF5",
    borderWidth: 1,
    borderColor: "#A7F3D0",
    paddingHorizontal: 7,
    paddingVertical: 2,
    borderRadius: 6,
    gap: 4,
  },
  typeBadgeText: {
    fontSize: 10.5,
    fontWeight: "700",
    color: "#047857",
  },
  categoryBadge: {
    flexDirection: "row",
    alignItems: "center",
    backgroundColor: "#EEF2FF",
    borderWidth: 1,
    borderColor: "#C7D2FE",
    paddingHorizontal: 7,
    paddingVertical: 2,
    borderRadius: 6,
    gap: 4,
  },
  categoryBadgeText: {
    fontSize: 10.5,
    fontWeight: "700",
    color: "#4338CA",
  },
  gpsBadge: {
    flexDirection: "row",
    alignItems: "center",
    backgroundColor: "#E0E7FF",
    paddingHorizontal: 6,
    paddingVertical: 2,
    borderRadius: 6,
    gap: 3,
  },
  gpsBadgeText: {
    fontSize: 10,
    fontWeight: "700",
    color: "#4338CA",
  },
  menuBtn: {
    padding: 4,
    borderRadius: 6,
    alignItems: "center",
    justifyContent: "center",
  },
  dealerRow: {
    flexDirection: "row",
    alignItems: "center",
    gap: 6,
    marginTop: 6,
  },
  dealerText: {
    fontSize: 12.5,
    fontWeight: "700",
    color: "#374151",
  },
  locationText: {
    fontSize: 12,
    color: "#6B7280",
    flex: 1,
  },
  locationLabel: {
    color: "#9CA3AF",
    fontSize: 11,
  },
  locationValue: {
    color: "#374151",
    fontWeight: "600",
    fontSize: 12,
  },
  locationDivider: {
    color: "#D1D5DB",
    fontSize: 11,
  },
  dealerAddressText: {
    fontSize: 12,
    color: "#6B7280",
    flex: 1,
  },
  footerLoader: {
    paddingVertical: 16,
    alignItems: "center",
    justifyContent: "center",
    flexDirection: "row",
    gap: 8,
  },
  footerLoaderText: {
    fontSize: 12,
    color: "#6B7280",
  },
  centerLoading: {
    paddingTop: 60,
    alignItems: "center",
    justifyContent: "center",
    gap: 8,
  },
  loadingText: {
    fontSize: 13,
    color: "#6B7280",
  },
  emptyText: {
    textAlign: "center",
    marginTop: 40,
    fontSize: 14,
    color: "#9CA3AF",
    fontWeight: "600",
  },
  fab: {
    position: "absolute",
    right: 20,
    bottom: 24,
    width: 56,
    height: 56,
    borderRadius: 28,
    backgroundColor: "#7367F0",
    alignItems: "center",
    justifyContent: "center",
    elevation: 8,
    shadowColor: "#000",
    shadowOpacity: 0.3,
    shadowRadius: 6,
    shadowOffset: { width: 0, height: 4 },
  },
  menuOverlay: {
    flex: 1,
    backgroundColor: "transparent",
  },
  menuCard: {
    position: "absolute",
    backgroundColor: "#FFFFFF",
    borderRadius: 12,
    width: 175,
    shadowColor: "#000",
    shadowOpacity: 0.15,
    shadowRadius: 10,
    elevation: 8,
    borderWidth: 1,
    borderColor: "#E5E7EB",
    overflow: "hidden",
  },
  menuRow: {
    flexDirection: "row",
    alignItems: "center",
    paddingVertical: 12,
    paddingHorizontal: 14,
    gap: 10,
  },
  menuRowBorder: {
    borderBottomWidth: 1,
    borderBottomColor: "#F3F4F6",
  },
  menuText: {
    fontSize: 13,
    fontWeight: "600",
    color: "#374151",
  },
});
