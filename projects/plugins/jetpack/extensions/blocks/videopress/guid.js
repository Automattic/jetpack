/**
 * Whether a value is a VideoPress GUID, the only form request paths are built from.
 *
 * @param {*} guid - Value to check.
 * @return {boolean} True for eight letters or digits.
 */
export const isVideoPressGuid = guid => typeof guid === 'string' && /^[a-zA-Z0-9]{8}$/.test( guid );
