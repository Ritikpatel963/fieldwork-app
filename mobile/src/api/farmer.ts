import { requestJson } from "./http";

export interface FarmerProfile {
  id: number;
  farmer_code?: string;
  name: string;
  mobile: string;
  father_or_husband_name?: string | null;
  state?: string;
  district_id?: number | null;
  district?: { id: number; name: string } | null;
  area_id?: number | null;
  area?: { id: number; name: string } | null;
  village?: string | null;
  address?: string | null;
  pincode?: string | null;
  total_land_acres?: number | null;
  major_crops?: string | null;
  irrigation_type?: string | null;
  soil_type?: string | null;
  latitude?: number | null;
  longitude?: number | null;
  is_active: boolean;
  submitted_by?: number | null;
}

export interface NewFarmerPayload {
  name: string;
  mobile: string;
  father_or_husband_name?: string;
  state?: string;
  district?: string;
  district_id?: number;
  area?: string;
  area_id?: number;
  village?: string;
  address?: string;
  pincode?: string;
  total_land_acres?: number;
  major_crops?: string;
  irrigation_type?: string;
  soil_type?: string;
  latitude?: number;
  longitude?: number;
}

export interface GetFarmersParams {
  district_id?: number;
  district_ids?: number[];
  area_id?: number;
  area_ids?: number[];
  search?: string;
  page?: number;
  per_page?: number;
}

export interface PaginatedFarmersResponse {
  success: boolean;
  data: FarmerProfile[];
  pagination: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    has_more: boolean;
  };
}

export const getFarmers = async (
  params?: GetFarmersParams
): Promise<PaginatedFarmersResponse> => {
  const query = new URLSearchParams();
  if (params?.district_id) query.append("district_id", String(params.district_id));
  if (params?.district_ids?.length) query.append("district_ids", params.district_ids.join(","));
  if (params?.area_id) query.append("area_id", String(params.area_id));
  if (params?.area_ids?.length) query.append("area_ids", params.area_ids.join(","));
  if (params?.search) query.append("search", params.search);
  if (params?.page) query.append("page", String(params.page));
  if (params?.per_page) query.append("per_page", String(params.per_page));

  const qs = query.toString();
  return await requestJson<PaginatedFarmersResponse>(`/farmers${qs ? `?${qs}` : ""}`);
};

export const getFarmerDetails = async (
  id: number
): Promise<{ success: boolean; data: FarmerProfile }> => {
  return await requestJson<{ success: boolean; data: FarmerProfile }>(`/farmers/${id}`);
};

export const submitFarmer = async (
  payload: NewFarmerPayload
): Promise<{ success: boolean; message: string; data?: FarmerProfile }> => {
  return await requestJson<{ success: boolean; message: string; data?: FarmerProfile }>("/farmers", {
    method: "POST",
    body: payload,
  });
};

