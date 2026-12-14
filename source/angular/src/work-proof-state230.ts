export const proofOptions = {
  swiss: ['id','passport'],
  c: ['c'],
  permit: ['b','l','g','other'],
  other: ['exemption']
} as const;
export type Situation = keyof typeof proofOptions;
export type ProofType = (typeof proofOptions)[Situation][number];
export type ProofStatus = 'missing'|'pending'|'verified'|'rejected'|'expiring'|'expired'|'unavailable'|'declared'|'resubmit'|'reviewed';
export interface WorkProof {
  status: ProofStatus;
  revision: string;
  situation: Situation|'';
  proofType: ProofType|'';
  source: 'upload'|'identity'|'';
  validUntil: string|null;
  hasFile: boolean;
  keep?: boolean;
  uploadedAt: number|null;
  expiresAt: number|null;
  reviewedAt: number|null;
  reason: ''|'unreadable'|'incomplete'|'different'|'outdated'|'proof';
  identityReference?: string;
}
export function proofAttention(status?:string):number{
  switch(status){
    case 'expired':case 'rejected':case 'resubmit':return 3;
    case 'declared':case 'reviewed':case 'expiring':return 2;
    case 'missing':return 1;
    default:return 0;
  }
}

