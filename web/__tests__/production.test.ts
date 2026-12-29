import { afterEach, describe, expect, it, vi } from 'vitest';
import { parseOpaqueQrToken } from '../src/domain/qrPolicy';
import type { DocumentRecord, Personnel } from '../src/domain/types';
import { LaravelSanctumGateway, MAX_UPLOAD_BYTES } from '../src/services/webApiClient';
import { parseWebHash } from '../src/utils/hashRouter';
import { isPendingReceiptForActor } from '../src/utils/sentFilter';

const gateway = () => new LaravelSanctumGateway(() => 'https://api.example.ph/api/v1', () => 'tok', false);

afterEach(() => vi.unstubAllGlobals());

describe('production rules', () => {
  it('reads the receive code printed on a slip, with or without the dash', () => {
    expect(parseOpaqueQrToken('9f4a-8b12')).toEqual({ kind: 'document', opaqueToken: '9F4A-8B12' });
    expect(parseOpaqueQrToken('9F4A8B12')).toEqual({ kind: 'document', opaqueToken: '9F4A8B12' });
  });

  it('survives a damaged link', () => {
    expect(parseWebHash('#/verify/%')).toMatchObject({ route: 'verify', verifyToken: '%' });
  });

  it('refuses a file over the host limit before sending anything', async () => {
    const fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);
    const file = new File([new Uint8Array(MAX_UPLOAD_BYTES + 1)], 'scan.pdf', { type: 'application/pdf' });
    await expect(
      gateway().uploadRevision({ documentId: 'd', file, sha256Checksum: 'x', revisionNote: 'n' }),
    ).rejects.toThrow(/up to 4 MB/);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('lets the person named on a transfer receive it from another office', () => {
    const doc = {
      currentOffice: { id: 'off-b' },
      transactions: [{ status: 'pending', fromUserId: 'usr-a', toUserId: 'usr-c' }],
    } as unknown as DocumentRecord;
    const person = (id: string, office: string) => ({ id, office: { id: office } }) as unknown as Personnel;
    expect(isPendingReceiptForActor(doc, person('usr-c', 'off-z'))).toBe(true);
    expect(isPendingReceiptForActor(doc, person('usr-d', 'off-z'))).toBe(false);
    expect(isPendingReceiptForActor(doc, person('usr-a', 'off-b'))).toBe(false);
  });

  it('sends the emailed code with the registration', async () => {
    const fetchMock = vi.fn<typeof fetch>(async () => new Response('{"message":"ok"}', { status: 201 }));
    vi.stubGlobal('fetch', fetchMock);
    await gateway().register({
      emailCode: '492013',
      fullName: 'A',
      employeeId: 'E-1',
      email: 'a@b.ph',
      position: 'P',
      officeCode: 'ICT',
      password: 'x',
    });
    expect(JSON.parse(String(fetchMock.mock.calls[0][1]?.body)).email_code).toBe('492013');
  });
});
