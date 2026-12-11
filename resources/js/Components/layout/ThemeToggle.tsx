import { Button } from '@/Components/ui/Button';
import { useTheme } from '@/Hooks/useTheme';
import { Moon, Sun } from 'lucide-react';

export function ThemeToggle() {
    const { theme, toggle } = useTheme();
    const next = theme === 'dark' ? 'light' : 'dark';

    return (
        <Button variant="ghost" size="icon" onClick={toggle} aria-label={`Switch to ${next} mode`}>
            {theme === 'dark' ? <Sun className="h-4 w-4" aria-hidden="true" /> : <Moon className="h-4 w-4" aria-hidden="true" />}
        </Button>
    );
}
