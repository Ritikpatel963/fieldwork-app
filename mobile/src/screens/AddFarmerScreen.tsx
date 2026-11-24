import { MaterialCommunityIcons } from "@expo/vector-icons";
import { useNavigation } from "@react-navigation/native";
import type { NativeStackNavigationProp } from "@react-navigation/native-stack";
import { useEffect, useRef, useState } from "react";
import {
  ActivityIndicator,
  Modal,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";

import KeyboardAwareScreen from "../components/KeyboardAwareScreen";
import ScreenHeader from "../components/ScreenHeader";
import { submitFarmer, type NewFarmerPayload } from "../api/farmer";
import { getMasterLocations, type District, type Area } from "../api/master";
import indiaLocationsData from "../data/india_states_districts.json";
import { useAlert } from "../context/AlertModalContext";
import type { RootStackParamList } from "../navigation/RootNavigator";

type Nav = NativeStackNavigationProp<RootStackParamList, "AddFarmer">;

const COMMON_CROPS = [
  "Wheat",
  "Paddy / Rice",
  "Cotton",
  "Soybean",
  "Mustard",
  "Maize",
  "Sugarcane",
  "Gram / Chana",
];

const IRRIGATION_TYPES = [
  { key: "Borewell", label: "Borewell", icon: "water-pump" },
  { key: "Canal", label: "Canal", icon: "water" },
  { key: "Drip", label: "Drip", icon: "sprinkler-variant" },
  { key: "Rainfed", label: "Rainfed", icon: "weather-rainy" },
  { key: "Well", label: "Open Well", icon: "water-well-outline" },
] as const;

const SOIL_TYPES = [
  { key: "Black Soil", label: "Black (Kali)" },
  { key: "Red Soil", label: "Red (Lal)" },
  { key: "Alluvial", label: "Alluvial (Domat)" },
  { key: "Sandy", label: "Sandy / Loamy" },
] as const;

export default function AddFarmerScreen() {
  const navigation = useNavigation<Nav>();
  const insets = useSafeAreaInsets();
  const { showSuccess, showError, showWarning } = useAlert();

  // Input refs for smooth chained keyboard navigation
  const mobileRef = useRef<TextInput>(null);
  const fatherNameRef = useRef<TextInput>(null);
  const areaRef = useRef<TextInput>(null);
  const addressRef = useRef<TextInput>(null);
  const pincodeRef = useRef<TextInput>(null);
  const landAcresRef = useRef<TextInput>(null);

  // Locations State (All-India JSON)
  const [selectedState, setSelectedState] = useState<string>("Madhya Pradesh");
  const [selectedDistrictName, setSelectedDistrictName] = useState<string>("");
  const [locationPicker, setLocationPicker] = useState<"state" | "district" | null>(null);
  const [locationSearch, setLocationSearch] = useState<string>("");

  // Backend Districts lookup to resolve database district_id if available
  const [dbDistricts, setDbDistricts] = useState<District[]>([]);

  // Form State
  const [name, setName] = useState("");
  const [mobile, setMobile] = useState("");
  const [fatherOrHusbandName, setFatherOrHusbandName] = useState("");
  const [manualArea, setManualArea] = useState("");
  const [address, setAddress] = useState("");
  const [pincode, setPincode] = useState("");
  const [totalLandAcres, setTotalLandAcres] = useState("");
  const [selectedCrops, setSelectedCrops] = useState<Record<string, boolean>>({});
  const [customCrop, setCustomCrop] = useState("");
  const [irrigationType, setIrrigationType] = useState<string>("Borewell");
  const [soilType, setSoilType] = useState<string>("Black Soil");

  const [focusedField, setFocusedField] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    getMasterLocations()
      .then((res) => {
        if (res.data) setDbDistricts(res.data);
      })
      .catch(() => {});
  }, []);

  function toggleCrop(crop: string) {
    setSelectedCrops((prev) => ({
      ...prev,
      [crop]: !prev[crop],
    }));
  }

  async function handleSubmit() {
    if (!name.trim()) {
      showWarning("Required Field", "Please enter the Farmer's Full Name.");
      return;
    }
    if (!mobile.trim()) {
      showWarning("Required Field", "Please enter the Mobile Number.");
      return;
    }
    if (mobile.trim().length < 10) {
      showWarning("Invalid Mobile", "Please enter a valid 10-digit mobile number.");
      return;
    }
    if (!selectedDistrictName) {
      showWarning("Required Field", "Please select a District.");
      return;
    }
    if (pincode.trim() && pincode.trim().length !== 6) {
      showWarning("Invalid Pincode", "Pincode must be exactly 6 digits.");
      return;
    }

    // Resolve matching district_id if found in master
    const matchedDist = dbDistricts.find(
      (d) => d.name.toLowerCase() === selectedDistrictName.toLowerCase()
    );

    // Build major crops string
    const activeCrops = Object.entries(selectedCrops)
      .filter(([, v]) => v)
      .map(([k]) => k);
    if (customCrop.trim()) {
      activeCrops.push(customCrop.trim());
    }
    const majorCropsStr = activeCrops.join(", ");

    setSubmitting(true);
    try {
      const payload: NewFarmerPayload = {
        name: name.trim(),
        mobile: mobile.trim(),
        father_or_husband_name: fatherOrHusbandName.trim() || undefined,
        state: selectedState,
        district: selectedDistrictName,
        district_id: matchedDist?.id,
        area: manualArea.trim() || undefined,
        address: address.trim() || undefined,
        pincode: pincode.trim() || undefined,
        total_land_acres: totalLandAcres ? parseFloat(totalLandAcres) : undefined,
        major_crops: majorCropsStr || undefined,
        irrigation_type: irrigationType || undefined,
        soil_type: soilType || undefined,
      };

      const res = await submitFarmer(payload);
      if (res.success) {
        showSuccess(
          "Farmer Registered Successfully",
          res.message || "New farmer added and assigned to your portfolio.",
          () => navigation.goBack()
        );
      } else {
        showError("Registration Failed", res.message || "Failed to submit farmer. Please verify details.");
      }
    } catch (err: any) {
      showError("Network Error", err.message || "Could not connect to server. Please try again.");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <View style={styles.container}>
      <ScreenHeader title="Add New Farmer" onBack={() => navigation.goBack()} bgColor="#7367F0" />

      <KeyboardAwareScreen contentStyle={styles.scrollContent}>
        {/* Top Info Banner */}
        <View style={styles.infoBanner}>
          <View style={styles.infoIconWrap}>
            <MaterialCommunityIcons name="account-cowboy-hat-outline" size={22} color="#7367F0" />
          </View>
          <View style={styles.infoContent}>
            <Text style={styles.infoTitle}>New Farmer Registration</Text>
            <Text style={styles.infoText}>
              Register a farmer with land acreage and crop profile. Location will be recorded automatically on your first visit.
            </Text>
          </View>
        </View>

        {/* ── Card 1: Farmer Personal Information ───────────────────────── */}
        <View style={styles.card}>
          <View style={styles.cardHeader}>
            <View style={[styles.headerIconWrap, { backgroundColor: "#EDE9FE" }]}>
              <MaterialCommunityIcons name="account-outline" size={20} color="#7367F0" />
            </View>
            <View style={{ flex: 1, marginLeft: 10 }}>
              <Text style={styles.cardTitle}>Personal Information</Text>
              <Text style={styles.cardSubtitle}>Farmer name, mobile & father's name</Text>
            </View>
          </View>

          {/* Farmer Full Name */}
          <View style={styles.field}>
            <Text style={styles.label}>
              Farmer Full Name <Text style={styles.required}>*</Text>
            </Text>
            <View style={[styles.inputWrap, focusedField === "name" && styles.inputWrapFocused]}>
              <MaterialCommunityIcons
                name="account-edit-outline"
                size={18}
                color={focusedField === "name" ? "#7367F0" : "#9CA3AF"}
              />
              <TextInput
                style={styles.inputWithIcon}
                placeholder="e.g. Ramesh Patel"
                placeholderTextColor="#9CA3AF"
                value={name}
                onChangeText={setName}
                onFocus={() => setFocusedField("name")}
                onBlur={() => setFocusedField(null)}
                returnKeyType="next"
                onSubmitEditing={() => mobileRef.current?.focus()}
              />
            </View>
          </View>

          {/* Mobile Number */}
          <View style={styles.field}>
            <Text style={styles.label}>
              Mobile Number <Text style={styles.required}>*</Text>
            </Text>
            <View style={[styles.inputWrap, focusedField === "mobile" && styles.inputWrapFocused]}>
              <MaterialCommunityIcons
                name="phone-outline"
                size={18}
                color={focusedField === "mobile" ? "#7367F0" : "#9CA3AF"}
              />
              <TextInput
                ref={mobileRef}
                style={styles.inputWithIcon}
                placeholder="10-digit mobile number"
                placeholderTextColor="#9CA3AF"
                value={mobile}
                onChangeText={(v) => setMobile(v.replace(/[^0-9]/g, ""))}
                keyboardType="phone-pad"
                maxLength={10}
                onFocus={() => setFocusedField("mobile")}
                onBlur={() => setFocusedField(null)}
                returnKeyType="next"
                onSubmitEditing={() => fatherNameRef.current?.focus()}
              />
            </View>
          </View>

          {/* Father or Husband Name */}
          <View style={[styles.field, { marginBottom: 4 }]}>
            <Text style={styles.label}>Father's / Husband's Name</Text>
            <View style={[styles.inputWrap, focusedField === "father" && styles.inputWrapFocused]}>
              <MaterialCommunityIcons
                name="account-tie-outline"
                size={18}
                color={focusedField === "father" ? "#7367F0" : "#9CA3AF"}
              />
              <TextInput
                ref={fatherNameRef}
                style={styles.inputWithIcon}
                placeholder="e.g. Shivraj Patel"
                placeholderTextColor="#9CA3AF"
                value={fatherOrHusbandName}
                onChangeText={setFatherOrHusbandName}
                onFocus={() => setFocusedField("father")}
                onBlur={() => setFocusedField(null)}
                returnKeyType="next"
                onSubmitEditing={() => areaRef.current?.focus()}
              />
            </View>
          </View>
        </View>

        {/* ── Card 2: Location & Area Details ───────────────────────── */}
        <View style={styles.card}>
          <View style={styles.cardHeader}>
            <View style={[styles.headerIconWrap, { backgroundColor: "#FEF3C7" }]}>
              <MaterialCommunityIcons name="map-marker-radius-outline" size={20} color="#D97706" />
            </View>
            <View style={{ flex: 1, marginLeft: 10 }}>
              <Text style={styles.cardTitle}>Location & Village</Text>
              <Text style={styles.cardSubtitle}>State, district & local village address</Text>
            </View>
          </View>

          {/* State & District Selectors (All-India JSON) */}
          <View style={styles.row}>
            {/* State */}
            <View style={[styles.field, { flex: 1, marginRight: 6 }]}>
              <Text style={styles.label}>
                State <Text style={styles.required}>*</Text>
              </Text>
              <TouchableOpacity
                style={styles.selectWrap}
                activeOpacity={0.8}
                onPress={() => {
                  setLocationSearch("");
                  setLocationPicker("state");
                }}
              >
                <MaterialCommunityIcons name="map-outline" size={18} color="#7367F0" />
                <Text
                  numberOfLines={1}
                  style={[
                    styles.selectValueText,
                    !selectedState && styles.selectPlaceholderText,
                  ]}
                >
                  {selectedState || "Select State"}
                </Text>
                <MaterialCommunityIcons name="chevron-down" size={18} color="#9CA3AF" />
              </TouchableOpacity>
            </View>

            {/* District */}
            <View style={[styles.field, { flex: 1, marginLeft: 6 }]}>
              <Text style={styles.label}>
                District <Text style={styles.required}>*</Text>
              </Text>
              <TouchableOpacity
                style={styles.selectWrap}
                activeOpacity={0.8}
                onPress={() => {
                  if (selectedState) {
                    setLocationSearch("");
                    setLocationPicker("district");
                  } else {
                    showWarning("Select State", "Please select a State first.");
                  }
                }}
              >
                <MaterialCommunityIcons name="city-variant-outline" size={18} color="#7367F0" />
                <Text
                  numberOfLines={1}
                  style={[
                    styles.selectValueText,
                    !selectedDistrictName && styles.selectPlaceholderText,
                  ]}
                >
                  {selectedDistrictName || "Select District"}
                </Text>
                <MaterialCommunityIcons name="chevron-down" size={18} color="#9CA3AF" />
              </TouchableOpacity>
            </View>
          </View>

          {/* Area / Town / Beat (Manual - Identical to Party) */}
          <View style={styles.field}>
            <Text style={styles.label}>Area / Town / Beat</Text>
            <View style={[styles.inputWrap, focusedField === "area" && styles.inputWrapFocused]}>
              <MaterialCommunityIcons
                name="map-marker-radius-outline"
                size={18}
                color={focusedField === "area" ? "#7367F0" : "#9CA3AF"}
              />
              <TextInput
                ref={areaRef}
                style={styles.inputWithIcon}
                placeholder="e.g. Civil Lines, Main Market, Block A"
                placeholderTextColor="#9CA3AF"
                value={manualArea}
                onChangeText={setManualArea}
                onFocus={() => setFocusedField("area")}
                onBlur={() => setFocusedField(null)}
                returnKeyType="next"
                onSubmitEditing={() => addressRef.current?.focus()}
              />
            </View>
          </View>

          {/* Address / Landmark */}
          <View style={styles.field}>
            <Text style={styles.label}>Farmland Landmark / Address</Text>
            <View style={[styles.textareaWrap, focusedField === "address" && styles.inputWrapFocused]}>
              <MaterialCommunityIcons
                name="map-marker-outline"
                size={18}
                color={focusedField === "address" ? "#7367F0" : "#9CA3AF"}
                style={{ marginTop: 2 }}
              />
              <TextInput
                ref={addressRef}
                style={styles.textareaWithIcon}
                placeholder="e.g. Near Primary School / Canal road..."
                placeholderTextColor="#9CA3AF"
                value={address}
                onChangeText={setAddress}
                multiline
                numberOfLines={2}
                onFocus={() => setFocusedField("address")}
                onBlur={() => setFocusedField(null)}
              />
            </View>
          </View>

          {/* Pincode */}
          <View style={[styles.field, { marginBottom: 4 }]}>
            <Text style={styles.label}>Pincode</Text>
            <View style={[styles.inputWrap, focusedField === "pincode" && styles.inputWrapFocused]}>
              <MaterialCommunityIcons
                name="mailbox-outline"
                size={18}
                color={focusedField === "pincode" ? "#7367F0" : "#9CA3AF"}
              />
              <TextInput
                ref={pincodeRef}
                style={styles.inputWithIcon}
                placeholder="6-digit pincode"
                placeholderTextColor="#9CA3AF"
                value={pincode}
                onChangeText={(v) => setPincode(v.replace(/[^0-9]/g, ""))}
                keyboardType="number-pad"
                maxLength={6}
                onFocus={() => setFocusedField("pincode")}
                onBlur={() => setFocusedField(null)}
                returnKeyType="next"
                onSubmitEditing={() => landAcresRef.current?.focus()}
              />
            </View>
          </View>
        </View>

        {/* ── Card 3: Agricultural & Land Profile ───────────────────────── */}
        <View style={styles.card}>
          <View style={styles.cardHeader}>
            <View style={[styles.headerIconWrap, { backgroundColor: "#DCFCE7" }]}>
              <MaterialCommunityIcons name="sprout-outline" size={20} color="#059669" />
            </View>
            <View style={{ flex: 1, marginLeft: 10 }}>
              <Text style={styles.cardTitle}>Land & Crop Profile</Text>
              <Text style={styles.cardSubtitle}>Total acreage, major crops & irrigation</Text>
            </View>
          </View>

          {/* Total Land (in Acres) */}
          <View style={styles.field}>
            <Text style={styles.label}>Total Farmland Size (in Acres)</Text>
            <View style={[styles.inputWrap, focusedField === "land" && styles.inputWrapFocused]}>
              <MaterialCommunityIcons
                name="tractor"
                size={18}
                color={focusedField === "land" ? "#7367F0" : "#9CA3AF"}
              />
              <TextInput
                ref={landAcresRef}
                style={styles.inputWithIcon}
                placeholder="e.g. 8.5"
                placeholderTextColor="#9CA3AF"
                value={totalLandAcres}
                onChangeText={(v) => setTotalLandAcres(v.replace(/[^0-9.]/g, ""))}
                keyboardType="decimal-pad"
                onFocus={() => setFocusedField("land")}
                onBlur={() => setFocusedField(null)}
              />
            </View>
          </View>

          {/* Major Crops Selection Chips */}
          <View style={[styles.field, { marginBottom: 12 }]}>
            <Text style={styles.label}>Major Crops Grown</Text>
            <View style={styles.typeGrid}>
              {COMMON_CROPS.map((crop) => {
                const isActive = !!selectedCrops[crop];
                return (
                  <TouchableOpacity
                    key={crop}
                    style={[styles.typeChip, isActive && styles.typeChipActive]}
                    onPress={() => toggleCrop(crop)}
                    activeOpacity={0.8}
                  >
                    <MaterialCommunityIcons
                      name={isActive ? "check-circle" : "plus-circle-outline"}
                      size={16}
                      color={isActive ? "#7367F0" : "#6B7280"}
                    />
                    <Text style={[styles.typeChipText, isActive && styles.typeChipTextActive]}>
                      {crop}
                    </Text>
                  </TouchableOpacity>
                );
              })}
            </View>
            <View style={[styles.inputWrap, { marginTop: 8 }]}>
              <MaterialCommunityIcons name="tag-plus-outline" size={18} color="#9CA3AF" />
              <TextInput
                style={styles.inputWithIcon}
                placeholder="Other crops (comma separated)..."
                placeholderTextColor="#9CA3AF"
                value={customCrop}
                onChangeText={setCustomCrop}
              />
            </View>
          </View>

          {/* Irrigation Type Chips */}
          <View style={[styles.field, { marginBottom: 12 }]}>
            <Text style={styles.label}>Primary Irrigation Type</Text>
            <View style={styles.typeGrid}>
              {IRRIGATION_TYPES.map((t) => {
                const isActive = irrigationType === t.key;
                return (
                  <TouchableOpacity
                    key={t.key}
                    style={[styles.typeChip, isActive && styles.typeChipActive]}
                    onPress={() => setIrrigationType(t.key)}
                    activeOpacity={0.8}
                  >
                    <MaterialCommunityIcons
                      name={t.icon as any}
                      size={16}
                      color={isActive ? "#7367F0" : "#6B7280"}
                    />
                    <Text style={[styles.typeChipText, isActive && styles.typeChipTextActive]}>
                      {t.label}
                    </Text>
                  </TouchableOpacity>
                );
              })}
            </View>
          </View>

          {/* Soil Type Chips */}
          <View style={[styles.field, { marginBottom: 4 }]}>
            <Text style={styles.label}>Soil Type</Text>
            <View style={styles.typeGrid}>
              {SOIL_TYPES.map((st) => {
                const isActive = soilType === st.key;
                return (
                  <TouchableOpacity
                    key={st.key}
                    style={[styles.typeChip, isActive && styles.typeChipActive]}
                    onPress={() => setSoilType(st.key)}
                    activeOpacity={0.8}
                  >
                    <MaterialCommunityIcons
                      name={isActive ? "layers-outline" : "layers-off-outline"}
                      size={16}
                      color={isActive ? "#7367F0" : "#6B7280"}
                    />
                    <Text style={[styles.typeChipText, isActive && styles.typeChipTextActive]}>
                      {st.label}
                    </Text>
                  </TouchableOpacity>
                );
              })}
            </View>
          </View>
        </View>

        {/* ── Submit Button ────────────────────────────────────── */}
        <TouchableOpacity
          style={[styles.submitBtn, submitting && styles.submitBtnDisabled]}
          onPress={handleSubmit}
          disabled={submitting}
          activeOpacity={0.88}
        >
          {submitting ? (
            <View style={styles.submittingWrap}>
              <ActivityIndicator color="#FFFFFF" size="small" />
              <Text style={styles.submitBtnText}>Registering Farmer...</Text>
            </View>
          ) : (
            <View style={styles.submittingWrap}>
              <MaterialCommunityIcons name="check-circle-outline" size={20} color="#FFFFFF" />
              <Text style={styles.submitBtnText}>Register Farmer</Text>
            </View>
          )}
        </TouchableOpacity>
      </KeyboardAwareScreen>

      {/* ── State & District Picker Modal (Identical to AddPartyScreen) ── */}
      <Modal visible={!!locationPicker} animationType="slide" transparent>
        <View style={styles.modalOverlay}>
          <View style={styles.modalSheet}>
            <ScreenHeader
              title={locationPicker === "state" ? "Select State" : `Select District (${selectedState})`}
              onBack={() => setLocationPicker(null)}
              bgColor="#7367F0"
            />
            <View style={styles.modalSearchWrap}>
              <TextInput
                style={styles.modalSearchInput}
                placeholder={locationPicker === "state" ? "Search state..." : "Search district..."}
                placeholderTextColor="#8E8E8E"
                value={locationSearch}
                onChangeText={setLocationSearch}
                autoFocus
              />
              <MaterialCommunityIcons name="magnify" size={20} color="#7367F0" />
            </View>
            <ScrollView
              contentContainerStyle={[
                styles.modalList,
                { paddingBottom: Math.max(insets.bottom, 14) + 24 },
              ]}
              keyboardShouldPersistTaps="handled"
            >
              {locationPicker === "state" ? (
                indiaLocationsData
                  .filter((item) => item.state.toLowerCase().includes(locationSearch.trim().toLowerCase()))
                  .map((item) => {
                    const isSelected = selectedState === item.state;
                    return (
                      <TouchableOpacity
                        key={item.state}
                        style={[styles.modalItem, isSelected && styles.modalItemSelected]}
                        onPress={() => {
                          setSelectedState(item.state);
                          setSelectedDistrictName("");
                          setLocationPicker(null);
                        }}
                      >
                        <Text style={[styles.modalItemText, isSelected && styles.modalItemTextActive]}>
                          {item.state}
                        </Text>
                        {isSelected ? (
                          <MaterialCommunityIcons name="check-circle" size={20} color="#7367F0" />
                        ) : null}
                      </TouchableOpacity>
                    );
                  })
              ) : (
                (indiaLocationsData.find((item) => item.state === selectedState)?.districts || [])
                  .filter((d) => d.toLowerCase().includes(locationSearch.trim().toLowerCase()))
                  .map((distName) => {
                    const isSelected = selectedDistrictName === distName;
                    return (
                      <TouchableOpacity
                        key={distName}
                        style={[styles.modalItem, isSelected && styles.modalItemSelected]}
                        onPress={() => {
                          setSelectedDistrictName(distName);
                          setLocationPicker(null);
                        }}
                      >
                        <Text style={[styles.modalItemText, isSelected && styles.modalItemTextActive]}>
                          {distName}
                        </Text>
                        {isSelected ? (
                          <MaterialCommunityIcons name="check-circle" size={20} color="#7367F0" />
                        ) : null}
                      </TouchableOpacity>
                    );
                  })
              )}
            </ScrollView>
            <TouchableOpacity
              style={[
                styles.modalCancelBtn,
                { marginBottom: Math.max(insets.bottom, 14) + 14 },
              ]}
              onPress={() => setLocationPicker(null)}
            >
              <Text style={styles.modalCancelText}>Cancel</Text>
            </TouchableOpacity>
          </View>
        </View>
      </Modal>
    </View>
  );
}

const PURPLE = "#7367F0";

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: "#F4F4F8",
  },
  scrollContent: {
    padding: 14,
    paddingBottom: 40,
  },

  // Info Banner
  infoBanner: {
    flexDirection: "row",
    alignItems: "center",
    backgroundColor: "#EDE9FE",
    borderWidth: 1,
    borderColor: "#DDD6FE",
    borderRadius: 14,
    padding: 14,
    marginBottom: 14,
  },
  infoIconWrap: {
    width: 38,
    height: 38,
    borderRadius: 10,
    backgroundColor: "#FFFFFF",
    alignItems: "center",
    justifyContent: "center",
    marginRight: 12,
  },
  infoContent: {
    flex: 1,
  },
  infoTitle: {
    fontSize: 14,
    fontWeight: "800",
    color: "#5B21B6",
    marginBottom: 2,
  },
  infoText: {
    fontSize: 12,
    color: "#6D28D9",
    lineHeight: 16,
    fontWeight: "500",
  },

  // Card Structure
  card: {
    backgroundColor: "#FFFFFF",
    borderRadius: 16,
    padding: 16,
    marginBottom: 14,
    shadowColor: "#000",
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.05,
    shadowRadius: 8,
    elevation: 3,
  },
  cardHeader: {
    flexDirection: "row",
    alignItems: "center",
    marginBottom: 14,
    paddingBottom: 10,
    borderBottomWidth: 1,
    borderBottomColor: "#F3F4F6",
  },
  headerIconWrap: {
    width: 36,
    height: 36,
    borderRadius: 10,
    alignItems: "center",
    justifyContent: "center",
  },
  cardTitle: {
    fontSize: 15,
    fontWeight: "800",
    color: "#1F2937",
  },
  cardSubtitle: {
    fontSize: 11,
    color: "#6B7280",
    marginTop: 2,
  },

  // Form Fields
  field: {
    marginBottom: 14,
  },
  label: {
    fontSize: 12,
    fontWeight: "700",
    color: "#374151",
    marginBottom: 6,
  },
  required: {
    color: "#EF4444",
  },
  row: {
    flexDirection: "row",
  },

  // Inputs with Icons
  inputWrap: {
    flexDirection: "row",
    alignItems: "center",
    backgroundColor: "#F9FAFB",
    borderWidth: 1.2,
    borderColor: "#E5E7EB",
    borderRadius: 12,
    paddingHorizontal: 12,
    height: 48,
  },
  inputWrapFocused: {
    borderColor: PURPLE,
    backgroundColor: "#FFFFFF",
  },
  inputWithIcon: {
    flex: 1,
    fontSize: 14,
    color: "#1F2937",
    marginLeft: 8,
    fontWeight: "600",
  },
  textareaWrap: {
    flexDirection: "row",
    alignItems: "flex-start",
    backgroundColor: "#F9FAFB",
    borderWidth: 1.2,
    borderColor: "#E5E7EB",
    borderRadius: 12,
    paddingHorizontal: 12,
    paddingVertical: 10,
    minHeight: 70,
  },
  textareaWithIcon: {
    flex: 1,
    fontSize: 14,
    color: "#1F2937",
    marginLeft: 8,
    fontWeight: "500",
    textAlignVertical: "top",
  },

  // Dropdown Select Wrappers
  selectWrap: {
    flexDirection: "row",
    alignItems: "center",
    backgroundColor: "#F9FAFB",
    borderWidth: 1.2,
    borderColor: "#E5E7EB",
    borderRadius: 12,
    paddingHorizontal: 12,
    height: 48,
    justifyContent: "space-between",
  },
  selectValueText: {
    flex: 1,
    fontSize: 13,
    color: "#1F2937",
    fontWeight: "600",
    marginLeft: 6,
  },
  selectPlaceholderText: {
    color: "#9CA3AF",
    fontWeight: "500",
  },

  // Selection Chip Grid
  typeGrid: {
    flexDirection: "row",
    flexWrap: "wrap",
    gap: 8,
  },
  typeChip: {
    flexDirection: "row",
    alignItems: "center",
    gap: 6,
    paddingHorizontal: 12,
    paddingVertical: 8,
    borderRadius: 10,
    borderWidth: 1,
    borderColor: "#E5E7EB",
    backgroundColor: "#F9FAFB",
  },
  typeChipActive: {
    backgroundColor: "#EDE9FE",
    borderColor: PURPLE,
  },
  typeChipText: {
    fontSize: 12,
    fontWeight: "600",
    color: "#4B5563",
  },
  typeChipTextActive: {
    color: PURPLE,
    fontWeight: "800",
  },

  // Submit Button
  submitBtn: {
    backgroundColor: PURPLE,
    borderRadius: 14,
    paddingVertical: 15,
    alignItems: "center",
    justifyContent: "center",
    marginTop: 6,
    marginBottom: 20,
    shadowColor: PURPLE,
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.3,
    shadowRadius: 10,
    elevation: 5,
  },
  submitBtnDisabled: {
    opacity: 0.7,
  },
  submittingWrap: {
    flexDirection: "row",
    alignItems: "center",
    gap: 8,
  },
  submitBtnText: {
    color: "#FFFFFF",
    fontSize: 15,
    fontWeight: "800",
  },

  // Modal Styles
  modalOverlay: {
    flex: 1,
    backgroundColor: "rgba(0,0,0,0.5)",
    justifyContent: "flex-end",
  },
  modalSheet: {
    backgroundColor: "#fff",
    borderTopLeftRadius: 20,
    borderTopRightRadius: 20,
    maxHeight: "85%",
    overflow: "hidden",
  },
  modalSearchWrap: {
    flexDirection: "row",
    alignItems: "center",
    marginHorizontal: 14,
    marginTop: 12,
    marginBottom: 8,
    borderWidth: 1.5,
    borderColor: PURPLE,
    borderRadius: 12,
    paddingHorizontal: 12,
    height: 46,
  },
  modalSearchInput: {
    flex: 1,
    fontSize: 14,
    fontWeight: "600",
    color: PURPLE,
  },
  modalList: {
    paddingHorizontal: 14,
    paddingTop: 4,
  },
  modalItem: {
    flexDirection: "row",
    alignItems: "center",
    justifyContent: "space-between",
    paddingVertical: 14,
    borderBottomWidth: 1,
    borderBottomColor: "#F3F4F6",
  },
  modalItemSelected: {
    backgroundColor: "#F5F3FF",
  },
  modalItemText: {
    fontSize: 14,
    fontWeight: "600",
    color: "#1F2937",
  },
  modalItemTextActive: {
    color: PURPLE,
    fontWeight: "800",
  },
  modalCancelBtn: {
    backgroundColor: PURPLE,
    marginHorizontal: 14,
    borderRadius: 12,
    paddingVertical: 14,
    alignItems: "center",
  },
  modalCancelText: {
    color: "#FFFFFF",
    fontWeight: "800",
    fontSize: 15,
  },
});
