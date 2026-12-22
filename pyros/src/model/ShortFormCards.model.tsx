export interface ShortFormData {
    id: string
    name: string
}

export interface ShortFormCollection {
    standing: Array<ShortFormData>
    complex: Array<ShortFormData>
    building: Array<ShortFormData>
    heating_systems: Array<ShortFormData>
    hmv_systems: Array<ShortFormData>
    hvac_systems: Array<ShortFormData>
    lighting_systems: Array<ShortFormData>
    technology: Array<ShortFormData>
    vehicle: Array<ShortFormData>
    product: Array<ShortFormData>
    variable: Array<ShortFormData>
}

export enum ShortFormType {
    STANDING,
    COMPLEX,
    BUILDING,
    HEATING_SYSTEM,
    HMV_SYSTEM,
    HVAC_SYSTEM,
    LIGHTING_SYSTEM,
    TECHNOLOGY,
    VEHICLE,
    PRODUCT,
}
