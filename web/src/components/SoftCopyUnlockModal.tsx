import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { Clock, RefreshCw, Smartphone } from 'lucide-react';
import { DocumentUnlockChallenge } from '../domain/types';
import { useWebApp } from '../state/WebAppContext';
import { isPendingReceiptForActor } from '../utils/sentFilter';
import { ModalDialog } from './Modals';
import { QrCodeGraphic } from './QrCodeGraphic';

function formatCountdown(expiresAt: string, nowMs: number): string {
  const diffSec = Math.max(0, Math.floor((new Date(expiresAt).getTime() - nowMs) / 1000));
  const mins = Math.floor(diffSec / 60);
  const secs = diffSec % 60;
  return `${mins}:${String(secs).padStart(2, '0')}`;
}

/**
 * Live Desktop -> Mobile Soft Copy Unlock QR Modal.
 * Displays a persistent 5-minute Unlock QR & 6-char code that stays active across
 * modal close/reopen until its timer expires. The phone scan or typed code is
 * the proof of receipt; the web cannot confirm it on its own.
 */
export const SoftCopyUnlockModal: React.FC = () => {
  const {
    actor,
    documents,
    softCopyUnlockDocId,
    closeSoftCopyUnlock,
    createUnlockChallenge,
    subscribeInstantSync,
    openDocument,
    notify,
  } = useWebApp();

  const doc = useMemo(
    () => (softCopyUnlockDocId ? documents.find((d) => d.id === softCopyUnlockDocId) ?? null : null),
    [documents, softCopyUnlockDocId],
  );

  const [challenge, setChallenge] = useState<DocumentUnlockChallenge | null>(null);
  const [loadingChallenge, setLoadingChallenge] = useState(false);
  const [challengeError, setChallengeError] = useState<string | null>(null);
  const [nowMs, setNowMs] = useState(() => Date.now());
  const loadChallenge = useCallback(
    async (documentId: string) => {
      setLoadingChallenge(true);
      setChallengeError(null);
      try {
        const created = await createUnlockChallenge(documentId);
        setChallenge(created);
        setNowMs(Date.now());
      } catch (err) {
        setChallenge(null);
        setChallengeError(
          err instanceof Error ? err.message : 'Unable to generate unlock QR right now.',
        );
      } finally {
        setLoadingChallenge(false);
      }
    },
    [createUnlockChallenge],
  );

  // Load (or reuse active unexpired) challenge whenever opened for a document
  useEffect(() => {
    if (!softCopyUnlockDocId) {
      setChallenge(null);
      setChallengeError(null);
      return;
    }
    void loadChallenge(softCopyUnlockDocId);
  }, [softCopyUnlockDocId, loadChallenge]);

  // Countdown tick every second while challenge is visible
  useEffect(() => {
    if (!softCopyUnlockDocId || !challenge) return;
    const id = window.setInterval(() => setNowMs(Date.now()), 1000);
    return () => window.clearInterval(id);
  }, [softCopyUnlockDocId, challenge]);

  // Auto-detect when Tracely Mobile unlocks this document via Realtime / live sync
  const isStillSealed = Boolean(
    doc && (isPendingReceiptForActor(doc, actor) || Boolean(doc.isSealed)),
  );

  useEffect(() => {
    if (!softCopyUnlockDocId || !doc) return;
    if (!isStillSealed) {
      const unlockedId = doc.id;
      closeSoftCopyUnlock();
      notify('success', 'Soft Copy unlocked & synced across your devices.');
      openDocument(unlockedId);
    }
  }, [softCopyUnlockDocId, doc, isStillSealed, closeSoftCopyUnlock, notify, openDocument]);

  // Instant SSE stream (with automatic fallback poll) while waiting on Tracely Mobile
  useEffect(() => {
    if (!softCopyUnlockDocId || !challenge) return;
    return subscribeInstantSync();
  }, [softCopyUnlockDocId, challenge, subscribeInstantSync]);

  if (!softCopyUnlockDocId || !doc) return null;

  const latest = doc.transactions[doc.transactions.length - 1] ?? null;
  const fromOffice = latest?.fromOffice ?? doc.originOffice;
  const fromUser = latest?.fromUserName ?? doc.originUserName;
  const isExpired = Boolean(challenge && new Date(challenge.expiresAt).getTime() <= nowMs);

  return (
    <ModalDialog
      open={Boolean(softCopyUnlockDocId)}
      onClose={closeSoftCopyUnlock}
      title="Scan with your phone to receive"
      subtitle={`Soft Copy from ${fromOffice.code}${fromUser ? ` · ${fromUser}` : ''}`}
    >
      <div className="unlock-qr-stage" data-testid="web-soft-copy-unlock-modal">
        {loadingChallenge ? (
          <div className="unlock-qr-placeholder">Loading active Unlock QR...</div>
        ) : challengeError ? (
          <div className="unlock-qr-error">
            <span>{challengeError}</span>
            <button
              type="button"
              className="btn btn-soft"
              style={{ minHeight: 32, padding: '4px 12px', fontSize: 12 }}
              onClick={() => void loadChallenge(doc.id)}
            >
              <RefreshCw size={13} /> Try Again
            </button>
          </div>
        ) : challenge ? (
          <>
            <div className={`unlock-qr-frame ${isExpired ? 'unlock-qr-frame-expired' : ''}`}>
              <QrCodeGraphic value={challenge.qrPayload} size={172} />
            </div>

            <div className="unlock-short-code-box">
              <span className="unlock-short-code-label">
                {isExpired
                  ? 'Unlock code expired'
                  : 'Can’t scan? Type this code on your phone'}
              </span>
              <span className="mono unlock-short-code-val" data-testid="web-unlock-short-code">
                {challenge.shortCode}
              </span>
              <span className="unlock-duration-pill" data-testid="web-unlock-duration">
                <Clock size={12} />
                {isExpired
                  ? 'Expired'
                  : `Valid for ${formatCountdown(challenge.expiresAt, nowMs)}`}
              </span>
            </div>

            <div className="unlock-live-row">
              <span className="unlock-live-status">
                <Smartphone size={14} />
                {isExpired
                  ? 'Code expired — generate a new 5-minute code'
                  : `Waiting for Tracely Mobile · ${formatCountdown(challenge.expiresAt, nowMs)}`}
              </span>
              {isExpired ? (
                <button
                  type="button"
                  className="btn btn-amber"
                  data-testid="web-unlock-regenerate-btn"
                  style={{ minHeight: 30, padding: '4px 10px', fontSize: 11.5 }}
                  onClick={() => void loadChallenge(doc.id)}
                >
                  <RefreshCw size={12} /> New Code
                </button>
              ) : null}
            </div>
          </>
        ) : null}

      </div>
    </ModalDialog>
  );
};
