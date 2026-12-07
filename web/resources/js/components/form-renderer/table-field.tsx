import { Button } from '@/components/ui/button';
import type { Field, TableColumn } from '@/types/form-dsl';
import { Plus, Trash2 } from 'lucide-react';
import { FieldControl } from './field-control';
import { formatValue } from './format';

type Row = Record<string, unknown>;

interface TableFieldProps {
    field: Field;
    value: unknown;
    onChange?: (value: Row[]) => void;
    errors?: Record<string, string>;
    readOnly?: boolean;
}

const columnAsField = (fieldId: string, rowIndex: number, column: TableColumn) => ({
    id: `${fieldId}-${rowIndex}-${column.id}`,
    type: column.type,
    options: column.options,
    multiple: column.multiple,
});

export function TableField({ field, value, onChange, errors = {}, readOnly }: TableFieldProps) {
    const columns = field.columns ?? [];
    const fixedRows = field.rows ?? null;
    const current = Array.isArray(value) ? (value as Row[]) : [];
    const rows: Row[] = fixedRows ? fixedRows.map((_, i) => current[i] ?? {}) : current;

    const setCell = (rowIndex: number, columnId: string, cellValue: unknown) => {
        const next = rows.map((row, i) => (i === rowIndex ? { ...row, [columnId]: cellValue } : row));
        onChange?.(next);
    };

    return (
        <div className="space-y-2">
            <div className="overflow-x-auto rounded-md border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50">
                        <tr>
                            {fixedRows && <th className="px-3 py-2 text-left font-medium" />}
                            {columns.map((column) => (
                                <th key={column.id} className="px-3 py-2 text-left font-medium">
                                    {column.label}
                                    {column.required === 'required' && !readOnly && <span className="text-destructive"> *</span>}
                                </th>
                            ))}
                            {!fixedRows && !readOnly && <th className="w-10" />}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={columns.length + 1} className="text-muted-foreground px-3 py-4 text-center">
                                    Aucune ligne.
                                </td>
                            </tr>
                        )}
                        {rows.map((row, rowIndex) => (
                            <tr key={rowIndex} className="border-t align-top">
                                {fixedRows && <th className="px-3 py-2 text-left font-medium whitespace-nowrap">{fixedRows[rowIndex]}</th>}
                                {columns.map((column) => {
                                    const error = errors[`${field.id}.${rowIndex}.${column.id}`];

                                    return (
                                        <td key={column.id} className="px-3 py-2">
                                            {readOnly ? (
                                                formatValue(column, row[column.id])
                                            ) : (
                                                <>
                                                    <FieldControl
                                                        field={columnAsField(field.id, rowIndex, column)}
                                                        value={row[column.id] ?? null}
                                                        onChange={(v) => setCell(rowIndex, column.id, v)}
                                                        invalid={Boolean(error)}
                                                        compact
                                                    />
                                                    {error && <p className="text-destructive mt-1 text-xs">{error}</p>}
                                                </>
                                            )}
                                        </td>
                                    );
                                })}
                                {!fixedRows && !readOnly && (
                                    <td className="px-1 py-2">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Supprimer la ligne"
                                            onClick={() => onChange?.(rows.filter((_, i) => i !== rowIndex))}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {!fixedRows && !readOnly && (
                <Button type="button" variant="outline" size="sm" onClick={() => onChange?.([...rows, {}])}>
                    <Plus className="size-4" /> Ajouter une ligne
                </Button>
            )}
        </div>
    );
}
