# DepEd SDO Oriental Mindoro — DocsTrack Mobile (React Native Android)

Dedicated React Native (`0.88.1`) + TypeScript mobile companion app structured cleanly around the **Four Pillars of Object-Oriented Programming**.

## Clean Folder Architecture

```text
src/
├── domain/                  # Pure TypeScript OOP entities, enums & security policies (zero RN/DOM imports)
│   ├── base/                # BaseEntity (UUID identity + invariants), DomainRuleError
│   ├── enums/               # ConfidentialityTier, AvailabilityStatus, RoutingScope, ReceiptStatus, AuditAction
│   ├── entities/            # Personnel, Document, DocumentVersion, RoutingTransaction, DocumentCategory, School, OfflineAttachment, AuditLogEntry
│   └── security/            # AccessPolicy (Abstraction/Inheritance), QrPayload (Polymorphism), NativeImageSanitizer (pure-TS SHA-256 + EXIF strip metadata)
├── repositories/
│   ├── contracts/           # IDocumentRepository, IAuditRepository, ISecureTokenStore (Abstraction)
│   └── memory/              # Synthetic RA-10173-safe in-memory implementations
├── services/                # AuthSessionService, DocumentRoutingService, QrResolutionService, CategoryService, OfflineSyncService
├── state/                   # AppServiceContext (Constructor DI container -> React Native hooks)
├── data/                    # Strictly synthetic SDO Oriental Mindoro seed data (zero real PII)
└── ui/
    ├── theme/               # Design tokens (SDO_COLORS)
    ├── components/          # Badges, QrCodeGraphic (react-native-svg + qrcode), ModalSheet, EmptyState, SanitizedCaptureCard
    ├── layout/              # MobileShell (SafeAreaView + Header + Toast), BottomNav
    ├── screens/             # LoginScreen, InboxScreen, DocumentDetailScreen, ScannerScreen, CategoriesScreen, NotificationsScreen, ProfileScreen
    ├── sheets/              # AcknowledgeSheet, ForwardSheet, ActionRemarksSheet, CameraCaptureSheet, PresignedViewerModal, CategoryDeclareSheet, RevisionUploadSheet, AuditInspectorSheet
    └── utils/               # Hermes-safe date/byte formatters
```

## Run on Connected Android Device (`adb`)

```powershell
cd c:\docstrack\mobile
npm test
npx react-native run-android
```

## Build the app to share

1. Make your own signing key once, and keep a copy somewhere safe. Updates only install over the old app when they use the same key.

   ```powershell
   cd c:\docstrack\mobile\android\app
   keytool -genkeypair -v -keystore tracely.keystore -alias tracely -keyalg RSA -keysize 2048 -validity 10000
   ```

2. Create `mobile/android/keystore.properties` (Git ignores it):

   ```properties
   storeFile=tracely.keystore
   storePassword=...
   keyAlias=tracely
   keyPassword=...
   ```

3. Check `PRODUCTION_API_BASE_URL` in `src/config/ApiConfig.ts`. For a new release, raise the version there and in `android/app/build.gradle`.
4. Run `cd c:\docstrack\mobile\android` then `.\gradlew assembleRelease`. The app is `app/build/outputs/apk/release/app-release.apk`.
5. Upload the APK to a GitHub Release and paste its link in the Admin portal, under the Android app section.
