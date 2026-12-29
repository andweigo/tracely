import {
  OfficeSummary,
  Personnel,
  ProfileUpdatePayload,
  UserWorkflowPreferences,
} from '../../domain/entities/Personnel';
import type { ActiveDeviceSession } from '../../domain/entities/UserSecurityProfile';
import { AvailabilityStatus } from '../../domain/enums/DomainEnums';

export interface LoginResult {
  readonly bearerToken: string;
  readonly expiresAt: string;
  readonly user: Personnel;
}

export interface RegisterAccountPayload {
  readonly emailCode: string;
  readonly fullName: string;
  readonly employeeId: string;
  readonly email: string;
  readonly position: string;
  readonly officeCode: string;
  readonly customOfficeName?: string | null;
  readonly password: string;
  readonly deviceName: string;
}

export type PendingApprovalStatus = 'pending' | 'approved' | 'rejected';

export interface PendingRegistrationSummary {
  readonly fullName: string;
  readonly employeeId: string;
  readonly email: string;
  readonly position: string;
  readonly officeCode: string;
  readonly officeName: string;
  readonly submittedAt: string;
}

export interface PendingRegistrationRecord extends PendingRegistrationSummary {
  readonly status: PendingApprovalStatus;
  readonly statusToken: string | null;
  readonly message: string;
  readonly checkedAt?: string | null;
}

export interface RegistrationStatusResult {
  readonly status: PendingApprovalStatus;
  readonly canSignIn: boolean;
  readonly message: string;
  readonly submitted?: PendingRegistrationSummary | null;
}

export interface RegistrationResult {
  readonly pendingApproval: boolean;
  readonly message: string;
  readonly statusToken?: string | null;
  readonly submitted?: PendingRegistrationSummary | null;
  readonly session: LoginResult | null;
}

export interface AdminCreateUserPayload {
  readonly fullName: string;
  readonly employeeId: string;
  readonly email: string;
  readonly position: string;
  readonly officeId: string;
  readonly role: string;
  readonly password: string;
}

export interface AdminUpdateUserPayload {
  readonly fullName?: string;
  readonly email?: string;
  readonly role?: string;
  readonly officeId?: string;
  readonly position?: string;
  readonly availability?: AvailabilityStatus;
  readonly active?: boolean;
  readonly newPassword?: string;
}

export interface IAuthRepository {
  login(identifier: string, password: string, deviceName: string): Promise<LoginResult>;
  listSignUpOffices?(): Promise<ReadonlyArray<OfficeSummary>>;
  requestEmailCode?(email: string): Promise<{ message: string; devCode?: string }>;
  register(payload: RegisterAccountPayload): Promise<RegistrationResult>;
  checkRegistrationStatus?(statusToken: string): Promise<RegistrationStatusResult>;
  fetchCurrentProfile(): Promise<Personnel>;
  updateAvailability(
    status: AvailabilityStatus,
    delegateId?: string | null,
    availabilityUntil?: string | null,
  ): Promise<Personnel>;
  updateProfile?(patch: ProfileUpdatePayload): Promise<Personnel>;
  updatePreferences?(
    patch: Partial<UserWorkflowPreferences>,
  ): Promise<{ user: Personnel; preferences: UserWorkflowPreferences }>;
  listActiveSessions(): Promise<ReadonlyArray<ActiveDeviceSession>>;
  revokeOtherSessions(): Promise<number>;
  changePassword(currentPassword: string, newPassword: string): Promise<void>;
  requestPasswordReset?(identifier: string): Promise<{ message: string; devResetCode?: string }>;
  confirmPasswordReset?(
    identifier: string,
    resetCode: string,
    newPassword: string,
  ): Promise<string>;
  listPendingUsers?(): Promise<ReadonlyArray<Personnel>>;
  approveUser?(userId: string): Promise<Personnel>;
  rejectUser?(userId: string, reason?: string): Promise<void>;
  listAdminUsers?(): Promise<ReadonlyArray<Personnel>>;
  createAdminUser?(payload: AdminCreateUserPayload): Promise<Personnel>;
  updateAdminUser?(userId: string, patch: AdminUpdateUserPayload): Promise<Personnel>;
  createAdminOffice?(payload: { code: string; name: string }): Promise<OfficeSummary>;
  updateAdminOffice?(
    officeId: string,
    patch: { code?: string; name?: string },
  ): Promise<OfficeSummary>;
  logout(): Promise<void>;
}
