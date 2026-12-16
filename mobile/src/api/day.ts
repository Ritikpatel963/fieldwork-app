/**
 * Day API
 * Manages the day lifecycle: start, status check, end.
 * POST/GET /api/day/*
 */
import AsyncStorage from "@react-native-async-storage/async-storage";
import { requestFormData, requestJson } from "./http";

const DAY_STATUS_CACHE_KEY = "fieldwork_day_status_cache";

function getLocalDateKey(): string {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, "0");
  const d = String(now.getDate()).padStart(2, "0");
  return `${y}-${m}-${d}`;
}

export type DayStartData = {
  id: number;
  date: string;
  status: "submitted" | "approved" | "flagged";
  opening_km: number | null;
  opening_km_image: string | null;
  vehicle_no: string | null;
  tour_purpose: { id: number; name: string } | null;
  tour_type: { id: number; name: string } | null;
  vehicle_type: { id: number; name: string } | null;
  district?: { id: number; name: string } | null;
  area?: { id: number; name: string } | null;
  area_name_custom?: string | null;
  visit_place?: string | null;
  remarks?: string | null;
  start_time?: string | null;
  end_time: string | null;
  total_orders?: number | null;
  total_sales?: number | null;
  total_collection?: number | null;
};

type DayStatusResponse = {
  success: boolean;
  day_started: boolean;
  data: DayStartData | null;
};

type DayStartResponse = {
  success: boolean;
  message: string;
  data: DayStartData;
};

/** GET /api/day/status — check if today's day is started */
export async function getDayStatus(): Promise<DayStatusResponse> {
  return requestJson<DayStatusResponse>("/day/status");
}

export async function getCachedDayStatus(
  userId?: number | null,
): Promise<DayStatusResponse | null> {
  if (!userId) return null;
  try {
    const raw = await AsyncStorage.getItem(DAY_STATUS_CACHE_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw) as {
      userId: number;
      date: string;
      status: DayStatusResponse;
    };
    if (parsed.userId !== userId || parsed.date !== getLocalDateKey()) {
      return null;
    }
    return parsed.status;
  } catch {
    return null;
  }
}

export async function setCachedDayStatus(
  userId: number | null | undefined,
  status: DayStatusResponse,
): Promise<void> {
  if (!userId) return;
  try {
    await AsyncStorage.setItem(
      DAY_STATUS_CACHE_KEY,
      JSON.stringify({
        userId,
        date: getLocalDateKey(),
        status,
      }),
    );
  } catch {}
}

export async function clearCachedDayStatus(): Promise<void> {
  try {
    await AsyncStorage.removeItem(DAY_STATUS_CACHE_KEY);
  } catch {}
}

/**
 * POST /api/day/start — submit Day Start form.
 * Uses FormData to support image upload.
 */
export async function submitDayStart(payload: {
  tour_purpose_id: number;
  tour_type_id: number;
  vehicle_type_id: number;
  vehicle_no?: string;
  opening_km?: string;
  opening_km_image_uri?: string | null; // local file URI from camera
  district_id?: number;
  area_id?: number;
  area_ids?: number[];
  area_name_custom?: string;
  party_ids?: number[];
  farmer_ids?: number[];
  visit_place?: string;
  remarks?: string;
}): Promise<DayStartResponse> {
  const form = new FormData();
  form.append("tour_purpose_id", String(payload.tour_purpose_id));
  form.append("tour_type_id", String(payload.tour_type_id));
  form.append("vehicle_type_id", String(payload.vehicle_type_id));

  if (payload.district_id) form.append("district_id", String(payload.district_id));
  if (payload.area_id) form.append("area_id", String(payload.area_id));
  if (payload.area_ids?.length) {
    payload.area_ids.forEach((id) => form.append("area_ids[]", String(id)));
  }
  if (payload.area_name_custom) form.append("area_name_custom", payload.area_name_custom);
  if (payload.vehicle_no) form.append("vehicle_no", payload.vehicle_no);
  if (payload.opening_km) form.append("opening_km", payload.opening_km);
  if (payload.visit_place) form.append("visit_place", payload.visit_place);
  if (payload.remarks) form.append("remarks", payload.remarks);

  if (payload.party_ids?.length) {
    payload.party_ids.forEach((id) => form.append("party_ids[]", String(id)));
  }

  if (payload.farmer_ids?.length) {
    payload.farmer_ids.forEach((id) => form.append("farmer_ids[]", String(id)));
  }

  // Attach photo if selected
  if (payload.opening_km_image_uri) {
    const filename =
      payload.opening_km_image_uri.split("/").pop() ?? "km_photo.jpg";
    const ext = filename.split(".").pop()?.toLowerCase() ?? "jpg";
    const mime = ext === "png" ? "image/png" : "image/jpeg";
    form.append("opening_km_photo", {
      uri: payload.opening_km_image_uri,
      name: filename,
      type: mime,
    } as any);
  }

  return requestFormData<DayStartResponse>("/day/start", form);
}

/**
 * POST /api/day/end
 * Uses FormData to support image upload.
 */
export async function submitDayEnd(payload: {
  closing_km?: string;
  closing_km_image_uri?: string | null;
  remarks?: string;
  total_orders?: string | number;
  total_sales?: string | number;
  total_collection?: string | number;
}): Promise<{ success: boolean; message: string }> {
  const form = new FormData();
  if (payload.closing_km) form.append("closing_km", payload.closing_km);
  if (payload.remarks) form.append("remarks", payload.remarks);
  if (payload.total_orders !== undefined && payload.total_orders !== "") {
    form.append("total_orders", String(payload.total_orders));
  }
  if (payload.total_sales !== undefined && payload.total_sales !== "") {
    form.append("total_sales", String(payload.total_sales));
  }
  if (payload.total_collection !== undefined && payload.total_collection !== "") {
    form.append("total_collection", String(payload.total_collection));
  }

  // Attach photo if selected
  if (payload.closing_km_image_uri) {
    const filename =
      payload.closing_km_image_uri.split("/").pop() ?? "km_closing_photo.jpg";
    const ext = filename.split(".").pop()?.toLowerCase() ?? "jpg";
    const mime = ext === "png" ? "image/png" : "image/jpeg";
    form.append("closing_km_photo", {
      uri: payload.closing_km_image_uri,
      name: filename,
      type: mime,
    } as any);
  }

  return requestFormData<{ success: boolean; message: string }>("/day/end", form);
}
