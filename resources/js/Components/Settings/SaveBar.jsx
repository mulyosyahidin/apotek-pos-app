import clsx from 'clsx';
import { Button } from '@/Components/Catalyst/button';

export default function SaveBar({ processing }) {
    return (
        <div className="flex justify-end">
            <Button
                type="submit"
                disabled={processing}
                className={clsx(
                    processing ? 'cursor-not-allowed' : 'cursor-pointer',
                )}
            >
                {processing ? 'Menyimpan...' : 'Simpan'}
            </Button>
        </div>
    );
}
