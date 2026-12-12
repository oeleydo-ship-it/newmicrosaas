import { Badge } from '@/Components/ui/Badge';
import { Pencil } from 'lucide-react';

export interface Provenance {
    source: string;
    label: string;
    confidence: number | null;
}

const LOW = 0.5;

/** Where a value came from and how sure we are. `edited` replaces it once the user has changed the field. */
export function SourceBadge({ info, edited }: { info?: Provenance; edited?: boolean }) {
    if (edited) {
        return (
            <Badge variant="primary" className="gap-1 font-normal">
                <Pencil className="h-3 w-3" aria-hidden="true" /> Edited by you
            </Badge>
        );
    }
    if (!info) return null;
    const pct = info.confidence === null ? null : Math.round(info.confidence * 100);
    const low = info.confidence !== null && info.confidence < LOW;

    return (
        <Badge variant={low ? 'warning' : info.source === 'ai' || info.source === 'unknown' ? 'outline' : 'default'} className="font-normal">
            {info.label}
            {pct !== null && <span className="ml-1">{low ? `· low confidence (${pct}%)` : `· ${pct}% sure`}</span>}
        </Badge>
    );
}
