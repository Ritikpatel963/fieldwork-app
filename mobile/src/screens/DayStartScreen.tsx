import { MaterialCommunityIcons, MaterialIcons } from "@expo/vector-icons";
import { useNavigation } from "@react-navigation/native";
import type { NativeStackNavigationProp } from "@react-navigation/native-stack";
import * as ImagePicker from "expo-image-picker";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
  ActivityIndicator,
  Alert,
  FlatList,
  Image,
  Modal,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from "react-native";
import { SafeAreaView, useSafeAreaInsets } from "react-native-safe-area-context";
import KeyboardAwareScreen from "../components/KeyboardAwareScreen";
import ScreenHeader from "../components/ScreenHeader";
import { optimizeImageForUpload } from "../utils/imageOptimizer";

import { submitDayStart } from "../api/day";
import {
  getDayStartFormData,
  getMasterPartiesPaginated,
} from "../api/master";
import type {
  MasterItem,
  TourPurpose,
  VehicleType,
  Party,
  District,
} from "../api/master";
import type { RootStackParamList } from "../navigation/RootNavigator";
import { LocationTrackingService } from "../services/LocationTrackingService";
import { getFarmers, type FarmerProfile } from "../api/farmer";

type Nav = NativeStackNavigationProp<RootStackParamList, "DayStart">;
type PickerKey = "tourPurpose" | "tourType" | "vehicleType";

export default function DayStartScreen() {
  const navigation = useNavigation<Nav>();

  // ── Master data from API ──────────────────────────────────────────────────
  const [tourPurposes, setTourPurposes] = useState<TourPurpose[]>([]);
  const [tourTypes, setTourTypes] = useState<MasterItem[]>([]);
  const [vehicleTypes, setVehicleTypes] = useState<VehicleType[]>([]);
  const [districts, setDistricts] = useState<District[]>([]);
  const [parties, setParties] = useState<Party[]>([]);
  const [partiesLoading, setPartiesLoading] = useState(false);
  const [partiesHasMore, setPartiesHasMore] = useState(false);
  const [partiesPage, setPartiesPage] = useState(1);
  const [farmers, setFarmers] = useState<FarmerProfile[]>([]);
  const [farmersLoading, setFarmersLoading] = useState(false);
  const [farmersHasMore, setFarmersHasMore] = useState(false);
  const [farmersPage, setFarmersPage] = useState(1);
  const [masterLoading, setMasterLoading] = useState(true);
  const partyReqIdRef = useRef(0);
  const farmerReqIdRef = useRef(0);

  // ── Form state ────────────────────────────────────────────────────────────
  const [tourPurpose, setTourPurpose] = useState<TourPurpose | null>(null);
  const [tourType, setTourType] = useState<MasterItem | null>(null);
  const [vehicleType, setVehicleType] = useState<VehicleType | null>(null);
  const [purposeDetails, setPurposeDetails] = useState("");
  const [selectedDistrictIds, setSelectedDistrictIds] = useState<Record<number, boolean>>({});
  const [selectedAreaIds, setSelectedAreaIds] = useState<Record<number, boolean>>({});
  const [vehicleNo, setVehicleNo] = useState("");
  const [openingKm, setOpeningKm] = useState("");
  const [kmPhotoUri, setKmPhotoUri] = useState<string | null>(null);
  const [selectedPartyIds, setSelectedPartyIds] = useState<
    Record<number, boolean>
  >({});
  const [selectedFarmerIds, setSelectedFarmerIds] = useState<
    Record<number, boolean>
  >({});

  // ── UI state ──────────────────────────────────────────────────────────────
  const [pickerOpen, setPickerOpen] = useState<PickerKey | null>(null);
  const [districtModalOpen, setDistrictModalOpen] = useState(false);
  const [areaModalOpen, setAreaModalOpen] = useState(false);
  const [partyModalOpen, setPartyModalOpen] = useState(false);
  const [partySearch, setPartySearch] = useState("");
  const [farmerSearch, setFarmerSearch] = useState("");
  const [placesModalTab, setPlacesModalTab] = useState<"dealers" | "farmers">("dealers");
  const [submitting, setSubmitting] = useState(false);

  // ── Load master data on mount (single combined endpoint) ─────────────────
  useEffect(() => {
    (async () => {
      setMasterLoading(true);
      try {
        const res = await getDayStartFormData();
        const form = res.data;
        setTourPurposes(form.tour_purposes ?? []);
        setTourTypes(form.tour_types ?? []);
        setVehicleTypes(form.vehicle_types ?? []);
        setDistricts(form.locations ?? []);
        setParties(form.parties ?? []);
        setPartiesHasMore((form.parties_total ?? 0) > (form.parties?.length ?? 0));

        // Set defaults
        if (form.tour_purposes?.length) setTourPurpose(form.tour_purposes[0]);
        if (form.tour_types?.length) setTourType(form.tour_types[0]);
        if (form.vehicle_types?.length) setVehicleType(form.vehicle_types[0]);
      } catch (e: any) {
        Alert.alert(
          "Error",
          e?.message || "Failed to load form data. Please check your connection.",
        );
      } finally {
        setMasterLoading(false);
      }
    })();
  }, []);

  // ── Camera / Gallery ──────────────────────────────────────────────────────
  async function openCamera() {
    const { status } = await ImagePicker.requestCameraPermissionsAsync();
    if (status !== "granted") {
      Alert.alert(
        "Permission needed",
        "Camera access is required to take KM photo.",
      );
      return;
    }
    const result = await ImagePicker.launchCameraAsync({
      mediaTypes: ImagePicker.MediaTypeOptions.Images,
      quality: 0.7,
      allowsEditing: false,
    });
    if (!result.canceled && result.assets.length > 0) {
      const optimizedUri = await optimizeImageForUpload(result.assets[0].uri);
      setKmPhotoUri(optimizedUri);
    }
  }

  // Removed openGallery for fraud prevention

  function showPhotoOptions() {
    openCamera();
  }

  // ── Multi-location derived state ──────────────────────────────────────────
  const selectedDistrictsList = useMemo(() => {
    return districts.filter((d) => selectedDistrictIds[d.id]);
  }, [districts, selectedDistrictIds]);

  const districtLabel = useMemo(() => {
    if (selectedDistrictsList.length === 0) return "Select District(s)";
    if (selectedDistrictsList.length === 1) return selectedDistrictsList[0].name;
    return `${selectedDistrictsList.length} Districts (${selectedDistrictsList.map((d) => d.name).join(", ")})`;
  }, [selectedDistrictsList]);

  const availableAreas = useMemo(() => {
    const sourceDistricts = selectedDistrictsList.length > 0 ? selectedDistrictsList : districts;
    const list: { id: number; name: string; subtitle?: string }[] = [];
    sourceDistricts.forEach((d) => {
      (d.areas ?? []).forEach((a) => {
        list.push({
          id: a.id,
          name: a.name,
          subtitle: selectedDistrictsList.length > 1 ? `District: ${d.name}` : undefined,
        });
      });
    });
    return list;
  }, [districts, selectedDistrictsList]);

  const selectedAreasList = useMemo(() => {
    return availableAreas.filter((a) => selectedAreaIds[a.id]);
  }, [availableAreas, selectedAreaIds]);

  const areaLabel = useMemo(() => {
    if (selectedAreasList.length === 0) {
      return selectedDistrictsList.length > 0 ? "All Areas in Selected District(s)" : "Select Area(s) / Beat(s)";
    }
    if (selectedAreasList.length === 1) return selectedAreasList[0].name;
    return `${selectedAreasList.length} Areas (${selectedAreasList.map((a) => a.name).join(", ")})`;
  }, [selectedAreasList, selectedDistrictsList]);

  // ── Load parties & farmers dynamically with debounced backend search & pagination ──
  const loadPartiesPage = useCallback(
    async (pageToLoad: number, searchStr: string, distIds: number[], areaIds: number[]) => {
      const reqId = ++partyReqIdRef.current;
      setPartiesLoading(true);
      try {
        const res = await getMasterPartiesPaginated({
          page: pageToLoad,
          per_page: 30,
          search: searchStr,
          district_ids: distIds.length > 0 ? distIds : undefined,
          area_ids: areaIds.length > 0 ? areaIds : undefined,
        });
        if (reqId !== partyReqIdRef.current) return;
        if (res.success && res.data) {
          setParties((prev) => (pageToLoad === 1 ? res.data : [...prev, ...res.data]));
          setPartiesHasMore(Boolean(res.has_more));
          setPartiesPage(pageToLoad);
        }
      } catch (err) {
        console.warn("Failed to load parties for selected area/district:", err);
      } finally {
        if (reqId === partyReqIdRef.current) setPartiesLoading(false);
      }
    },
    [],
  );

  const loadFarmersPage = useCallback(
    async (pageToLoad: number, searchStr: string, distIds: number[], areaIds: number[]) => {
      const reqId = ++farmerReqIdRef.current;
      setFarmersLoading(true);
      try {
        const res = await getFarmers({
          page: pageToLoad,
          per_page: 30,
          search: searchStr.trim() || undefined,
          district_ids: distIds.length > 0 ? distIds : undefined,
          area_ids: areaIds.length > 0 ? areaIds : undefined,
        });
        if (reqId !== farmerReqIdRef.current) return;
        if (res?.data) {
          setFarmers((prev) => (pageToLoad === 1 ? res.data : [...prev, ...res.data]));
          setFarmersHasMore(Boolean(res.pagination?.has_more));
          setFarmersPage(pageToLoad);
        }
      } catch (err) {
        console.warn("Failed to load farmers for selected area/district:", err);
      } finally {
        if (reqId === farmerReqIdRef.current) setFarmersLoading(false);
      }
    },
    [],
  );

  const selectedDistIdsArr = useMemo(
    () => Object.entries(selectedDistrictIds).filter(([, v]) => v).map(([k]) => Number(k)),
    [selectedDistrictIds],
  );

  const selectedAreaIdsArr = useMemo(
    () => Object.entries(selectedAreaIds).filter(([, v]) => v).map(([k]) => Number(k)),
    [selectedAreaIds],
  );

  useEffect(() => {
    if (!partyModalOpen) return;
    const timer = setTimeout(() => {
      loadPartiesPage(1, partySearch, selectedDistIdsArr, selectedAreaIdsArr);
    }, 300);
    return () => clearTimeout(timer);
  }, [partyModalOpen, partySearch, selectedDistIdsArr, selectedAreaIdsArr, loadPartiesPage]);

  useEffect(() => {
    if (!partyModalOpen) return;
    const timer = setTimeout(() => {
      loadFarmersPage(1, farmerSearch, selectedDistIdsArr, selectedAreaIdsArr);
    }, 300);
    return () => clearTimeout(timer);
  }, [partyModalOpen, farmerSearch, selectedDistIdsArr, selectedAreaIdsArr, loadFarmersPage]);

  const filteredParties = parties;
  const filteredFarmers = farmers;

  const selectedCount = useMemo(
    () => Object.values(selectedPartyIds).filter(Boolean).length,
    [selectedPartyIds],
  );

  const selectedFarmerCount = useMemo(
    () => Object.values(selectedFarmerIds).filter(Boolean).length,
    [selectedFarmerIds],
  );

  const totalPlacesSelected = selectedCount + selectedFarmerCount;
  const isVehicleNoRequired = vehicleType ? Boolean(vehicleType.requires_vehicle_no) : true;

  // ── Submit ────────────────────────────────────────────────────────────────
  async function handleSubmit() {
    if (!tourPurpose || !tourType || !vehicleType) {
      Alert.alert(
        "Incomplete",
        "Please select Tour Purpose, Tour Type and Vehicle Type.",
      );
      return;
    }

    if (isVehicleNoRequired && !vehicleNo.trim()) {
      Alert.alert(
        "Vehicle Number Required",
        "Please enter your Vehicle Number to start your day.",
      );
      return;
    }

    setSubmitting(true);
    try {
      const chosenDistrictId = selectedDistrictsList.length > 0 ? selectedDistrictsList[0].id : undefined;
      const chosenAreaId = selectedAreasList.length > 0 ? selectedAreasList[0].id : undefined;
      const chosenAreaIds = selectedAreasList.map((a) => a.id);
      const areaCustomNames = selectedAreasList.map((a) => a.name).join(", ");
      const visitPlaceStr =
        selectedDistrictsList.map((d) => d.name).join(", ") +
        (areaCustomNames ? ` (${areaCustomNames})` : "");

      await submitDayStart({
        tour_purpose_id: tourPurpose.id,
        tour_type_id: tourType.id,
        vehicle_type_id: vehicleType.id,
        district_id: chosenDistrictId,
        area_id: chosenAreaId,
        area_ids: chosenAreaIds.length > 0 ? chosenAreaIds : undefined,
        area_name_custom: areaCustomNames || undefined,
        visit_place: visitPlaceStr || undefined,
        remarks: purposeDetails.trim() || undefined,
        vehicle_no: vehicleNo.trim() || undefined,
        opening_km: openingKm || undefined,
        opening_km_image_uri: kmPhotoUri ?? undefined,
        party_ids: Object.entries(selectedPartyIds)
          .filter(([, v]) => v)
          .map(([k]) => Number(k)),
        farmer_ids: Object.entries(selectedFarmerIds)
          .filter(([, v]) => v)
          .map(([k]) => Number(k)),
      });

      // 🔥 START LOCATION TRACKING - Added for live location tracking
      try {
        await LocationTrackingService.startTracking();
        console.log("✅ Location tracking started successfully");
      } catch (locationError: any) {
        console.error("❌ Failed to start location tracking:", locationError);
        // Don't block Day Start if tracking fails, just notify user
        Alert.alert(
          "Location Tracking",
          "Unable to start location tracking. Please enable location permissions (Always Allow) in your device settings for accurate attendance tracking.",
          [{ text: "OK" }]
        );
      }

      Alert.alert(
        "Day Started Successfully",
        "Your day has been started successfully.",
        [{ text: "OK", onPress: () => navigation.goBack() }],
      );
    } catch (err: any) {
      if (err?.status === 409) {
        Alert.alert(
          "Already Started",
          "You have already started today's day.",
          [{ text: "OK", onPress: () => navigation.goBack() }],
        );
      } else {
        Alert.alert(
          "Error",
          err?.message ?? "Failed to start day. Please try again.",
        );
      }
    } finally {
      setSubmitting(false);
    }
  }

  // ── Loading state ─────────────────────────────────────────────────────────
  if (masterLoading) {
    return (
      <View style={{ flex: 1, backgroundColor: "#F4F4F8" }}>
        <ScreenHeader title="Day Start" onBack={() => navigation.goBack()} />
        <View style={styles.center}>
          <ActivityIndicator size="large" color="#7367F0" />
          <Text style={styles.loadingText}>Loading form data…</Text>
        </View>
      </View>
    );
  }

  return (
    <View style={{ flex: 1, backgroundColor: "#F4F4F8" }}>
      <ScreenHeader title="Day Start" onBack={() => navigation.goBack()} />

      <KeyboardAwareScreen contentStyle={styles.scrollContent}>
        <View style={styles.card}>
          {/* Tour Purpose */}
          <FieldSelect
            label="Tour Purpose"
            value={tourPurpose?.name ?? "—"}
            onPress={() => setPickerOpen("tourPurpose")}
          />

          {/* Specific Purpose Details / Plan Notes */}
          <FieldInput
            label="Tour Purpose Details / Plan Notes"
            value={purposeDetails}
            onChangeText={setPurposeDetails}
            placeholder="e.g. Field visits, market survey, order collection..."
          />

          {/* Tour Type */}
          <FieldSelect
            label="Tour Type"
            value={tourType?.name ?? "—"}
            onPress={() => setPickerOpen("tourType")}
          />

          {/* Vehicle Type */}
          <FieldSelect
            label="Vehicle Type"
            value={vehicleType?.name ?? "—"}
            onPress={() => setPickerOpen("vehicleType")}
          />

          {/* Vehicle No — Dynamic based on Vehicle Type setting */}
          <FieldInput
            label={isVehicleNoRequired ? "Vehicle No. *" : "Vehicle No. (Optional)"}
            value={vehicleNo}
            onChangeText={(v) => setVehicleNo(v.toUpperCase())}
            placeholder={isVehicleNoRequired ? "e.g. GJ01AB1234 / MH12AB1234" : "Optional (e.g. GJ01AB1234)"}
            autoCapitalize="characters"
          />

          {/* Destination / Tour Territory */}
          <View style={styles.sectionDivider}>
            <MaterialIcons name="place" size={18} color="#7367F0" />
            <Text style={styles.sectionTitle}>Tour Destination (Multi-Location)</Text>
          </View>

          {/* District Multi-Select */}
          <FieldSelect
            label="Target District(s) / Cities"
            value={districtLabel}
            onPress={() => setDistrictModalOpen(true)}
          />

          {/* Area Multi-Select */}
          <FieldSelect
            label="Target Area(s) / Beat(s) / Towns"
            value={areaLabel}
            onPress={() => setAreaModalOpen(true)}
          />

          {/* Places to Visit (Dealers & Farmers) */}
          <View style={styles.field}>
            <Text style={styles.fieldLabel}>Places To Visit (Dealers & Farmers)</Text>
            <TouchableOpacity
              style={styles.fieldRow}
              onPress={() => setPartyModalOpen(true)}
            >
              <Text
                style={[
                  styles.fieldValue,
                  !totalPlacesSelected && styles.fieldPlaceholder,
                ]}
              >
                {totalPlacesSelected
                  ? `${totalPlacesSelected} place(s) (${selectedCount} Dealers, ${selectedFarmerCount} Farmers)`
                  : filteredParties.length === 0 && filteredFarmers.length === 0
                  ? "No places registered (Prospecting Tour)"
                  : "Tap to select dealers & farmers"}
              </Text>
              <MaterialIcons
                name="keyboard-arrow-down"
                size={22}
                color="#7367F0"
              />
            </TouchableOpacity>
          </View>

          {filteredParties.length === 0 && filteredFarmers.length === 0 ? (
            <View style={styles.prospectingBanner}>
              <MaterialCommunityIcons name="information-outline" size={20} color="#4F46E5" />
              <View style={{ flex: 1, marginLeft: 8 }}>
                <Text style={styles.prospectingTitle}>
                  Area Prospecting / Market Survey
                </Text>
                <Text style={styles.prospectingSub}>
                  No registered dealers or farmers in {selectedAreasList.map((a) => a.name).join(", ") || selectedDistrictsList.map((d) => d.name).join(", ") || "this location"} yet. You can start your day directly to explore and register new parties/farmers on-the-go!
                </Text>
              </View>
            </View>
          ) : (
            <TouchableOpacity
              style={styles.bigButton}
              activeOpacity={0.92}
              onPress={() => setPartyModalOpen(true)}
            >
              <Text style={styles.bigButtonText}>
                {totalPlacesSelected
                  ? `Edit Places To Visit (${totalPlacesSelected} selected)`
                  : "Select Dealers & Farmers To Visit"}
              </Text>
            </TouchableOpacity>
          )}

          {/* Opening KM */}
          <FieldInput
            label="Opening K.M."
            value={openingKm}
            onChangeText={(v) => setOpeningKm(v.replace(/[^0-9.]/g, ""))}
            keyboardType="numeric"
            placeholder="e.g. 12345"
          />

          {/* KM Photo */}
          <TouchableOpacity
            style={styles.cameraWrap}
            activeOpacity={0.85}
            onPress={showPhotoOptions}
          >
            {kmPhotoUri ? (
              <View style={styles.photoPreviewWrap}>
                <Image
                  source={{ uri: kmPhotoUri }}
                  style={styles.photoPreview}
                />
                <TouchableOpacity
                  style={styles.retakeBtn}
                  onPress={showPhotoOptions}
                >
                  <MaterialIcons name="camera-alt" size={16} color="#fff" />
                  <Text style={styles.retakeText}>Retake</Text>
                </TouchableOpacity>
              </View>
            ) : (
              <View style={styles.cameraPlaceholder}>
                <MaterialCommunityIcons
                  name="camera-plus-outline"
                  size={48}
                  color="#7367F0"
                />
                <Text style={styles.cameraHint}>
                  Tap to take Opening KM photo
                </Text>
              </View>
            )}
          </TouchableOpacity>

          {/* Action Buttons */}
          <View style={styles.actionRow}>
            <TouchableOpacity
              style={[styles.actionBtn, styles.cancelBtn]}
              onPress={() => navigation.goBack()}
              disabled={submitting}
            >
              <Text style={[styles.actionText, { color: "#7367F0" }]}>
                Cancel
              </Text>
            </TouchableOpacity>
            <TouchableOpacity
              style={[
                styles.actionBtn,
                styles.startBtn,
                submitting && styles.btnDisabled,
              ]}
              onPress={handleSubmit}
              disabled={submitting}
            >
              {submitting ? (
                <ActivityIndicator color="#fff" size="small" />
              ) : (
                <Text style={styles.actionText}>Day Start Now</Text>
              )}
            </TouchableOpacity>
          </View>
        </View>
      </KeyboardAwareScreen>

      {/* Tour Purpose Picker */}
      <PickerModal
        visible={pickerOpen === "tourPurpose"}
        title="Tour Purpose"
        options={tourPurposes.map((x) => x.name)}
        onCancel={() => setPickerOpen(null)}
        onSelect={(val) => {
          setTourPurpose(tourPurposes.find((x) => x.name === val) ?? null);
          setPickerOpen(null);
        }}
      />

      {/* Tour Type Picker */}
      <PickerModal
        visible={pickerOpen === "tourType"}
        title="Tour Type"
        options={tourTypes.map((x) => x.name)}
        onCancel={() => setPickerOpen(null)}
        onSelect={(val) => {
          setTourType(tourTypes.find((x) => x.name === val) ?? null);
          setPickerOpen(null);
        }}
      />

      {/* Vehicle Type Picker */}
      <PickerModal
        visible={pickerOpen === "vehicleType"}
        title="Vehicle Type"
        options={vehicleTypes.map((x) => x.name)}
        onCancel={() => setPickerOpen(null)}
        onSelect={(val) => {
          setVehicleType(vehicleTypes.find((x) => x.name === val) ?? null);
          setPickerOpen(null);
        }}
      />

      {/* District Multi-Select Modal */}
      <MultiSelectModal
        visible={districtModalOpen}
        title="Select Target Districts"
        placeholder="Search district..."
        items={districts.map((d) => ({ id: d.id, name: d.name }))}
        selected={selectedDistrictIds}
        onToggle={(id) => {
          setSelectedDistrictIds((s) => ({ ...s, [id]: !s[id] }));
          setSelectedPartyIds({});
        }}
        onSelectAll={() => {
          const all: Record<number, boolean> = {};
          districts.forEach((d) => (all[d.id] = true));
          setSelectedDistrictIds(all);
          setSelectedPartyIds({});
        }}
        onClearAll={() => {
          setSelectedDistrictIds({});
          setSelectedAreaIds({});
          setSelectedPartyIds({});
          setSelectedFarmerIds({});
        }}
        onDone={() => setDistrictModalOpen(false)}
        onCancel={() => setDistrictModalOpen(false)}
      />

      {/* Area Multi-Select Modal */}
      <MultiSelectModal
        visible={areaModalOpen}
        title="Select Target Areas / Beats"
        placeholder="Search area / beat..."
        items={availableAreas}
        selected={selectedAreaIds}
        onToggle={(id) => {
          setSelectedAreaIds((s) => ({ ...s, [id]: !s[id] }));
          setSelectedPartyIds({});
          setSelectedFarmerIds({});
        }}
        onSelectAll={() => {
          const all: Record<number, boolean> = {};
          availableAreas.forEach((a) => (all[a.id] = true));
          setSelectedAreaIds(all);
          setSelectedPartyIds({});
          setSelectedFarmerIds({});
        }}
        onClearAll={() => {
          setSelectedAreaIds({});
          setSelectedPartyIds({});
          setSelectedFarmerIds({});
        }}
        onDone={() => setAreaModalOpen(false)}
        onCancel={() => setAreaModalOpen(false)}
      />

      {/* Places To Visit Modal (Dealers & Farmers) */}
      <PlacesToVisitModal
        visible={partyModalOpen}
        activeTab={placesModalTab}
        onTabChange={setPlacesModalTab}
        partyQuery={partySearch}
        onPartyQueryChange={setPartySearch}
        parties={filteredParties}
        partiesLoading={partiesLoading}
        partiesHasMore={partiesHasMore}
        onLoadMoreParties={() => {
          if (!partiesLoading && partiesHasMore) {
            loadPartiesPage(partiesPage + 1, partySearch, selectedDistIdsArr, selectedAreaIdsArr);
          }
        }}
        selectedParties={selectedPartyIds}
        onToggleParty={(id) => setSelectedPartyIds((s) => ({ ...s, [id]: !s[id] }))}
        farmerQuery={farmerSearch}
        onFarmerQueryChange={setFarmerSearch}
        farmers={filteredFarmers}
        farmersLoading={farmersLoading}
        farmersHasMore={farmersHasMore}
        onLoadMoreFarmers={() => {
          if (!farmersLoading && farmersHasMore) {
            loadFarmersPage(farmersPage + 1, farmerSearch, selectedDistIdsArr, selectedAreaIdsArr);
          }
        }}
        selectedFarmers={selectedFarmerIds}
        onToggleFarmer={(id) => setSelectedFarmerIds((s) => ({ ...s, [id]: !s[id] }))}
        onDone={() => setPartyModalOpen(false)}
        onCancel={() => setPartyModalOpen(false)}
      />
    </View>
  );
}

// ─── Sub-components ────────────────────────────────────────────────────────────

function FieldSelect({
  label,
  value,
  onPress,
}: {
  label: string;
  value: string;
  onPress: () => void;
}) {
  return (
    <TouchableOpacity
      style={styles.field}
      activeOpacity={0.9}
      onPress={onPress}
    >
      <Text style={styles.fieldLabel}>{label}</Text>
      <View style={styles.fieldRow}>
        <Text style={styles.fieldValue}>{value}</Text>
        <MaterialIcons name="keyboard-arrow-down" size={22} color="#7367F0" />
      </View>
    </TouchableOpacity>
  );
}

function FieldInput({
  label,
  value,
  onChangeText,
  keyboardType,
  placeholder,
  autoCapitalize,
}: {
  label: string;
  value: string;
  onChangeText: (v: string) => void;
  keyboardType?: "default" | "numeric";
  placeholder?: string;
  autoCapitalize?: "none" | "sentences" | "words" | "characters";
}) {
  return (
    <View style={styles.field}>
      <Text style={styles.fieldLabel}>{label}</Text>
      <TextInput
        style={styles.input}
        value={value}
        onChangeText={onChangeText}
        keyboardType={keyboardType}
        placeholder={placeholder}
        placeholderTextColor="#c7d2fe"
        autoCapitalize={autoCapitalize}
      />
    </View>
  );
}

function PickerModal({
  visible,
  title,
  options,
  onCancel,
  onSelect,
}: {
  visible: boolean;
  title: string;
  options: string[];
  onCancel: () => void;
  onSelect: (v: string) => void;
}) {
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={visible} animationType="slide" transparent>
      <View style={styles.modalOverlay}>
        <View style={styles.modalSheet}>
          <ScreenHeader title={title} onBack={onCancel} bgColor={PURPLE} />
          <ScrollView
            contentContainerStyle={[
              styles.modalList,
              { paddingBottom: Math.max(insets.bottom, 14) + 24 },
            ]}
          >
            {options.map((opt) => (
              <TouchableOpacity
                key={opt}
                style={styles.modalItem}
                onPress={() => onSelect(opt)}
              >
                <Text style={styles.modalItemText}>{opt}</Text>
              </TouchableOpacity>
            ))}
          </ScrollView>
          <TouchableOpacity
            style={[
              styles.modalCancelBtn,
              { marginBottom: Math.max(insets.bottom, 14) + 14 },
            ]}
            onPress={onCancel}
          >
            <Text style={styles.modalCancelText}>Cancel</Text>
          </TouchableOpacity>
        </View>
      </View>
    </Modal>
  );
}

function PlacesToVisitModal({
  visible,
  activeTab,
  onTabChange,
  partyQuery,
  onPartyQueryChange,
  parties,
  partiesLoading,
  partiesHasMore,
  onLoadMoreParties,
  selectedParties,
  onToggleParty,
  farmerQuery,
  onFarmerQueryChange,
  farmers,
  farmersLoading,
  farmersHasMore,
  onLoadMoreFarmers,
  selectedFarmers,
  onToggleFarmer,
  onDone,
  onCancel,
}: {
  visible: boolean;
  activeTab: "dealers" | "farmers";
  onTabChange: (tab: "dealers" | "farmers") => void;
  partyQuery: string;
  onPartyQueryChange: (v: string) => void;
  parties: Party[];
  partiesLoading: boolean;
  partiesHasMore: boolean;
  onLoadMoreParties: () => void;
  selectedParties: Record<number, boolean>;
  onToggleParty: (id: number) => void;
  farmerQuery: string;
  onFarmerQueryChange: (v: string) => void;
  farmers: FarmerProfile[];
  farmersLoading: boolean;
  farmersHasMore: boolean;
  onLoadMoreFarmers: () => void;
  selectedFarmers: Record<number, boolean>;
  onToggleFarmer: (id: number) => void;
  onDone: () => void;
  onCancel: () => void;
}) {
  const insets = useSafeAreaInsets();
  const dealerSelectedCount = Object.values(selectedParties).filter(Boolean).length;
  const farmerSelectedCount = Object.values(selectedFarmers).filter(Boolean).length;

  return (
    <Modal visible={visible} animationType="slide" transparent>
      <View style={styles.modalOverlay}>
        <View style={styles.modalSheet}>
          <ScreenHeader
            title="Places To Visit"
            onBack={onCancel}
            bgColor={PURPLE}
            rightElement={
              <TouchableOpacity style={styles.modalDoneBtn} onPress={onDone}>
                <Text style={styles.modalDoneText}>Done</Text>
              </TouchableOpacity>
            }
          />

          {/* Segmented Tab Bar */}
          <View style={styles.tabContainer}>
            <TouchableOpacity
              style={[styles.tabBtn, activeTab === "dealers" && styles.tabBtnActive]}
              onPress={() => onTabChange("dealers")}
              activeOpacity={0.8}
            >
              <MaterialCommunityIcons
                name="storefront-outline"
                size={16}
                color={activeTab === "dealers" ? "#fff" : "#6B7280"}
                style={{ marginRight: 6 }}
              />
              <Text style={[styles.tabText, activeTab === "dealers" && styles.tabTextActive]}>
                Dealers ({dealerSelectedCount})
              </Text>
            </TouchableOpacity>

            <TouchableOpacity
              style={[styles.tabBtn, activeTab === "farmers" && styles.tabBtnActive]}
              onPress={() => onTabChange("farmers")}
              activeOpacity={0.8}
            >
              <MaterialCommunityIcons
                name="sprout-outline"
                size={16}
                color={activeTab === "farmers" ? "#fff" : "#6B7280"}
                style={{ marginRight: 6 }}
              />
              <Text style={[styles.tabText, activeTab === "farmers" && styles.tabTextActive]}>
                Farmers ({farmerSelectedCount})
              </Text>
            </TouchableOpacity>
          </View>

          {/* Search Box */}
          <View style={styles.partySearchWrap}>
            <TextInput
              style={styles.partySearchInput}
              placeholder={
                activeTab === "dealers"
                  ? "Search dealer name or mobile..."
                  : "Search farmer, village, or crop..."
              }
              placeholderTextColor="#8E8E8E"
              value={activeTab === "dealers" ? partyQuery : farmerQuery}
              onChangeText={activeTab === "dealers" ? onPartyQueryChange : onFarmerQueryChange}
            />
            <MaterialIcons name="search" size={22} color="#7367F0" />
          </View>

          {/* Quick Select Actions */}
          <View style={styles.selectionQuickActions}>
            <TouchableOpacity
              style={styles.quickActionBtn}
              onPress={() => {
                if (activeTab === "dealers") {
                  parties.forEach((p) => onToggleParty(p.id));
                } else {
                  farmers.forEach((f) => onToggleFarmer(f.id));
                }
              }}
            >
              <Text style={styles.quickActionText}>Toggle All Shown</Text>
            </TouchableOpacity>
          </View>

          {/* Content List (Virtualized FlatList) */}
          {activeTab === "dealers" ? (
            <FlatList
              data={parties}
              keyExtractor={(item) => String(item.id)}
              keyboardShouldPersistTaps="handled"
              initialNumToRender={15}
              maxToRenderPerBatch={15}
              windowSize={5}
              onEndReached={onLoadMoreParties}
              onEndReachedThreshold={0.4}
              contentContainerStyle={[
                styles.partyList,
                { paddingBottom: Math.max(insets.bottom, 14) + 24 },
              ]}
              ListEmptyComponent={
                partiesLoading ? (
                  <View style={{ paddingVertical: 40, alignItems: "center" }}>
                    <ActivityIndicator size="small" color="#7367F0" />
                    <Text style={{ marginTop: 8, color: "#6B7280", fontSize: 13 }}>
                      Loading dealers...
                    </Text>
                  </View>
                ) : (
                  <Text style={styles.noParties}>No dealers found in this location</Text>
                )
              }
              ListFooterComponent={
                partiesLoading && parties.length > 0 ? (
                  <View style={{ paddingVertical: 14, alignItems: "center" }}>
                    <ActivityIndicator size="small" color="#7367F0" />
                  </View>
                ) : partiesHasMore ? (
                  <View style={{ paddingVertical: 8 }} />
                ) : null
              }
              renderItem={({ item }) => {
                const checked = !!selectedParties[item.id];
                return (
                  <TouchableOpacity
                    style={styles.partyRowItem}
                    onPress={() => onToggleParty(item.id)}
                  >
                    <MaterialCommunityIcons
                      name={
                        checked
                          ? "checkbox-marked-outline"
                          : "checkbox-blank-outline"
                      }
                      size={22}
                      color="#7367F0"
                    />
                    <View style={{ flex: 1 }}>
                      <Text style={styles.partyRowText}>{item.name}</Text>
                      {item.mobile ? (
                        <Text style={styles.partyRowSub}>{item.mobile}</Text>
                      ) : null}
                    </View>
                  </TouchableOpacity>
                );
              }}
            />
          ) : (
            <FlatList
              data={farmers}
              keyExtractor={(item) => String(item.id)}
              keyboardShouldPersistTaps="handled"
              initialNumToRender={15}
              maxToRenderPerBatch={15}
              windowSize={5}
              onEndReached={onLoadMoreFarmers}
              onEndReachedThreshold={0.4}
              contentContainerStyle={[
                styles.partyList,
                { paddingBottom: Math.max(insets.bottom, 14) + 24 },
              ]}
              ListEmptyComponent={
                farmersLoading ? (
                  <View style={{ paddingVertical: 40, alignItems: "center" }}>
                    <ActivityIndicator size="small" color="#7367F0" />
                    <Text style={{ marginTop: 8, color: "#6B7280", fontSize: 13 }}>
                      Loading farmers...
                    </Text>
                  </View>
                ) : (
                  <Text style={styles.noParties}>
                    No farmers registered in selected location yet.
                  </Text>
                )
              }
              ListFooterComponent={
                farmersLoading && farmers.length > 0 ? (
                  <View style={{ paddingVertical: 14, alignItems: "center" }}>
                    <ActivityIndicator size="small" color="#7367F0" />
                  </View>
                ) : farmersHasMore ? (
                  <View style={{ paddingVertical: 8 }} />
                ) : null
              }
              renderItem={({ item }) => {
                const checked = !!selectedFarmers[item.id];
                return (
                  <TouchableOpacity
                    style={styles.partyRowItem}
                    onPress={() => onToggleFarmer(item.id)}
                  >
                    <MaterialCommunityIcons
                      name={
                        checked
                          ? "checkbox-marked-outline"
                          : "checkbox-blank-outline"
                      }
                      size={22}
                      color="#7367F0"
                    />
                    <View style={{ flex: 1 }}>
                      <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between" }}>
                        <Text style={styles.partyRowText}>{item.name}</Text>
                        {item.total_land_acres ? (
                          <Text style={{ fontSize: 11, color: "#7367F0", fontWeight: "700" }}>
                            {item.total_land_acres} Acres
                          </Text>
                        ) : null}
                      </View>
                      {item.father_or_husband_name || item.area?.name || item.district?.name ? (
                        <Text style={styles.farmerVillageText}>
                          {[
                            item.father_or_husband_name ? `S/O ${item.father_or_husband_name}` : null,
                            item.area?.name ? `Area: ${item.area.name}` : null,
                            item.district?.name ? `Dist: ${item.district.name}` : null,
                          ]
                            .filter(Boolean)
                            .join(" • ")}
                        </Text>
                      ) : null}
                      {item.major_crops ? (
                        <View style={styles.farmerCropBadge}>
                          <MaterialCommunityIcons name="sprout" size={11} color="#059669" style={{ marginRight: 3 }} />
                          <Text style={styles.farmerCropText}>{item.major_crops}</Text>
                        </View>
                      ) : null}
                    </View>
                  </TouchableOpacity>
                );
              }}
            />
          )}
        </View>
      </View>
    </Modal>
  );
}

function MultiSelectModal({
  visible,
  title,
  placeholder = "Search...",
  items,
  selected,
  onToggle,
  onSelectAll,
  onClearAll,
  onDone,
  onCancel,
}: {
  visible: boolean;
  title: string;
  placeholder?: string;
  items: { id: number; name: string; subtitle?: string }[];
  selected: Record<number, boolean>;
  onToggle: (id: number) => void;
  onSelectAll?: () => void;
  onClearAll?: () => void;
  onDone: () => void;
  onCancel: () => void;
}) {
  const insets = useSafeAreaInsets();
  const [query, setQuery] = useState("");

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    if (!q) return items;
    return items.filter(
      (item) =>
        item.name.toLowerCase().includes(q) ||
        (item.subtitle && item.subtitle.toLowerCase().includes(q)),
    );
  }, [items, query]);

  const selectedCount = Object.values(selected).filter(Boolean).length;

  return (
    <Modal visible={visible} animationType="slide" transparent>
      <View style={styles.modalOverlay}>
        <View style={styles.modalSheet}>
          <ScreenHeader
            title={title}
            onBack={onCancel}
            bgColor={PURPLE}
            rightElement={
              <TouchableOpacity style={styles.modalDoneBtn} onPress={onDone}>
                <Text style={styles.modalDoneText}>Done ({selectedCount})</Text>
              </TouchableOpacity>
            }
          />
          <View style={styles.partySearchWrap}>
            <TextInput
              style={styles.partySearchInput}
              placeholder={placeholder}
              placeholderTextColor="#8E8E8E"
              value={query}
              onChangeText={setQuery}
            />
            <MaterialIcons name="search" size={22} color="#7367F0" />
          </View>
          {(onSelectAll || onClearAll) && (
            <View style={styles.selectionQuickActions}>
              {onSelectAll && (
                <TouchableOpacity onPress={onSelectAll} style={styles.quickActionBtn}>
                  <Text style={styles.quickActionText}>Select All</Text>
                </TouchableOpacity>
              )}
              {onClearAll && (
                <TouchableOpacity onPress={onClearAll} style={styles.quickActionBtn}>
                  <Text style={[styles.quickActionText, { color: "#EF4444" }]}>Clear All</Text>
                </TouchableOpacity>
              )}
            </View>
          )}
          <FlatList
            data={filtered}
            keyExtractor={(item) => String(item.id)}
            keyboardShouldPersistTaps="handled"
            initialNumToRender={20}
            maxToRenderPerBatch={20}
            windowSize={5}
            contentContainerStyle={[
              styles.partyList,
              { paddingBottom: Math.max(insets.bottom, 14) + 24 },
            ]}
            ListEmptyComponent={<Text style={styles.noParties}>No locations found</Text>}
            renderItem={({ item }) => {
              const checked = !!selected[item.id];
              return (
                <TouchableOpacity
                  style={styles.partyRowItem}
                  onPress={() => onToggle(item.id)}
                >
                  <MaterialCommunityIcons
                    name={
                      checked
                        ? "checkbox-marked-outline"
                        : "checkbox-blank-outline"
                    }
                    size={22}
                    color="#7367F0"
                  />
                  <View style={{ flex: 1 }}>
                    <Text style={styles.partyRowText}>{item.name}</Text>
                    {item.subtitle ? (
                      <Text style={styles.partyRowSub}>{item.subtitle}</Text>
                    ) : null}
                  </View>
                </TouchableOpacity>
              );
            }}
          />
        </View>
      </View>
    </Modal>
  );
}

// ─── Styles ────────────────────────────────────────────────────────────────────
const PURPLE = "#7367F0";

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: "#EDEDED" },
  center: { flex: 1, alignItems: "center", justifyContent: "center" },
  loadingText: { marginTop: 12, color: "#6b7280", fontSize: 14 },

  header: {
    backgroundColor: PURPLE,
    paddingHorizontal: 14,
    paddingVertical: 14,
    flexDirection: "row",
    alignItems: "center",
  },
  backBtn: { width: 40, height: 40, justifyContent: "center", alignItems: "flex-start" },
  headerTitle: {
    flex: 1,
    textAlign: "center",
    color: "#fff",
    fontSize: 18,
    fontWeight: "800",
  },

  scrollContent: { padding: 14, paddingBottom: 220 },
  card: {
    backgroundColor: "#fff",
    borderRadius: 18,
    padding: 14,
    elevation: 6,
  },

  field: {
    borderWidth: 1.5,
    borderColor: PURPLE,
    borderRadius: 12,
    paddingHorizontal: 14,
    paddingTop: 10,
    paddingBottom: 10,
    marginBottom: 12,
  },
  fieldLabel: {
    color: PURPLE,
    fontWeight: "800",
    fontSize: 12,
    marginBottom: 6,
  },
  fieldRow: {
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
  },
  fieldValue: { color: PURPLE, fontWeight: "800", fontSize: 16, flex: 1 },
  fieldPlaceholder: { color: "#c7d2fe", fontWeight: "600" },
  input: { height: 40, fontSize: 16, fontWeight: "700", color: PURPLE },

  bigButton: {
    backgroundColor: PURPLE,
    borderRadius: 12,
    paddingVertical: 14,
    alignItems: "center",
    marginBottom: 12,
  },
  bigButtonText: { color: "#fff", fontWeight: "900", fontSize: 16 },

  sectionDivider: {
    flexDirection: "row",
    alignItems: "center",
    gap: 6,
    marginVertical: 10,
    paddingTop: 8,
    borderTopWidth: 1,
    borderTopColor: "#EDE9FE",
  },
  sectionTitle: {
    fontSize: 12,
    fontWeight: "800",
    color: PURPLE,
    textTransform: "uppercase",
    letterSpacing: 0.5,
  },
  prospectingBanner: {
    backgroundColor: "#EEF2FF",
    borderWidth: 1,
    borderColor: "#C7D2FE",
    borderRadius: 12,
    padding: 12,
    flexDirection: "row",
    alignItems: "flex-start",
    marginBottom: 12,
  },
  prospectingTitle: {
    fontSize: 13,
    fontWeight: "800",
    color: "#312E81",
  },
  prospectingSub: {
    fontSize: 11,
    color: "#4338CA",
    marginTop: 2,
    lineHeight: 16,
  },

  // Camera
  cameraWrap: {
    borderWidth: 1.5,
    borderColor: PURPLE,
    borderRadius: 14,
    borderStyle: "dashed",
    marginBottom: 16,
    overflow: "hidden",
  },
  cameraPlaceholder: { alignItems: "center", paddingVertical: 24 },
  cameraHint: { color: PURPLE, fontSize: 13, fontWeight: "600", marginTop: 8 },
  photoPreviewWrap: { position: "relative" },
  photoPreview: { width: "100%", height: 160 },
  retakeBtn: {
    position: "absolute",
    bottom: 8,
    right: 8,
    backgroundColor: "rgba(115,103,240,0.85)",
    borderRadius: 8,
    flexDirection: "row",
    alignItems: "center",
    gap: 4,
    paddingHorizontal: 10,
    paddingVertical: 6,
  },
  retakeText: { color: "#fff", fontSize: 12, fontWeight: "700" },

  // Action
  actionRow: { flexDirection: "row", gap: 12 },
  actionBtn: {
    flex: 1,
    borderRadius: 12,
    paddingVertical: 16,
    alignItems: "center",
    justifyContent: "center",
  },
  cancelBtn: {
    backgroundColor: "#EDE9FE",
    borderWidth: 1.5,
    borderColor: PURPLE,
  },
  startBtn: { backgroundColor: PURPLE },
  btnDisabled: { opacity: 0.6 },
  actionText: { color: "#fff", fontWeight: "900", fontSize: 16 },

  // Modals
  modalOverlay: { flex: 1, backgroundColor: "rgba(0,0,0,0.15)" },
  modalSheet: { flex: 1, backgroundColor: "#fff" },
  modalHeader: {
    backgroundColor: PURPLE,
    paddingHorizontal: 14,
    paddingVertical: 14,
    flexDirection: "row",
    alignItems: "center",
  },
  modalBack: {
    width: 40,
    height: 40,
    borderRadius: 14,
    alignItems: "center",
    justifyContent: "center",
  },
  modalTitle: {
    flex: 1,
    textAlign: "center",
    color: "#fff",
    fontSize: 18,
    fontWeight: "800",
  },
  modalDoneBtn: {
    backgroundColor: "rgba(255,255,255,0.2)",
    borderRadius: 8,
    paddingHorizontal: 12,
    paddingVertical: 6,
  },
  modalDoneText: { color: "#fff", fontWeight: "800", fontSize: 14 },
  modalList: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 24 },
  modalItem: {
    paddingVertical: 18,
    borderBottomWidth: 1,
    borderBottomColor: "#EDEDED",
  },
  modalItemText: { color: PURPLE, fontWeight: "800", fontSize: 18 },
  modalCancelBtn: {
    backgroundColor: PURPLE,
    marginHorizontal: 16,
    marginBottom: 24,
    borderRadius: 14,
    paddingVertical: 16,
    alignItems: "center",
  },
  modalCancelText: { color: "#fff", fontWeight: "900", fontSize: 16 },

  // Party select
  partySearchWrap: {
    margin: 14,
    borderWidth: 1.5,
    borderColor: PURPLE,
    borderRadius: 12,
    paddingHorizontal: 14,
    flexDirection: "row",
    alignItems: "center",
    height: 48,
  },
  partySearchInput: { flex: 1, fontSize: 15, fontWeight: "700", color: PURPLE },
  partyList: { paddingHorizontal: 14, paddingBottom: 24 },
  partyRowItem: {
    flexDirection: "row",
    alignItems: "center",
    gap: 10,
    paddingVertical: 14,
    borderBottomWidth: 1,
    borderBottomColor: "#EDEDED",
  },
  partyRowText: {
    fontSize: 13,
    fontWeight: "800",
    color: "#111827",
    lineHeight: 17,
  },
  partyRowSub: { fontSize: 11, color: "#6b7280", marginTop: 2 },
  noParties: {
    textAlign: "center",
    color: "#9ca3af",
    fontSize: 14,
    marginTop: 40,
  },
  selectionQuickActions: {
    flexDirection: "row",
    justifyContent: "flex-end",
    gap: 12,
    paddingHorizontal: 16,
    paddingVertical: 8,
    borderBottomWidth: 1,
    borderBottomColor: "#EDEDED",
    backgroundColor: "#F9FAFB",
  },
  quickActionBtn: {
    paddingVertical: 4,
    paddingHorizontal: 8,
  },
  quickActionText: {
    fontSize: 12,
    color: "#7367F0",
    fontWeight: "700",
  },
  tabContainer: {
    flexDirection: "row",
    backgroundColor: "#F3F4F6",
    marginHorizontal: 14,
    marginTop: 10,
    borderRadius: 10,
    padding: 3,
  },
  tabBtn: {
    flex: 1,
    paddingVertical: 10,
    alignItems: "center",
    borderRadius: 8,
  },
  tabBtnActive: {
    backgroundColor: "#fff",
    shadowColor: "#000",
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.1,
    shadowRadius: 2,
    elevation: 2,
  },
  tabText: {
    fontSize: 13,
    fontWeight: "700",
    color: "#6B7280",
  },
  tabTextActive: {
    color: "#7367F0",
    fontWeight: "800",
  },
  farmerCropBadge: {
    backgroundColor: "#ECFDF5",
    paddingHorizontal: 8,
    paddingVertical: 2,
    borderRadius: 6,
    borderWidth: 1,
    borderColor: "#A7F3D0",
    alignSelf: "flex-start",
    marginTop: 4,
  },
  farmerCropText: {
    fontSize: 11,
    color: "#065F46",
    fontWeight: "700",
  },
  farmerVillageText: {
    fontSize: 11,
    color: "#4B5563",
    marginTop: 2,
  },
});
