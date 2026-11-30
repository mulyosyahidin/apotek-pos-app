import { Input, InputGroup } from '@/Components/Catalyst/input';

export default function PriceInput(props) {
    return (
        <InputGroup>
            <span
                data-slot="icon"
                aria-hidden="true"
                className="text-sm leading-5 sm:text-xs sm:leading-4"
            >
                Rp
            </span>
            <Input {...props} />
        </InputGroup>
    );
}
