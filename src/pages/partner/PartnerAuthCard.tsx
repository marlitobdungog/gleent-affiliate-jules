import type { ReactNode } from "react"
import { Handshake } from "lucide-react"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"

export function PartnerAuthCard({
  title, description, children,
}: {
  title: string
  description?: string
  children: ReactNode
}) {
  return (
    <main className="flex min-h-svh flex-col items-center justify-center bg-muted/40 p-6 md:p-10">
      <div className="flex w-full max-w-sm flex-col gap-6">
        <div className="flex flex-col items-center gap-2">
          <div className="flex size-10 items-center justify-center rounded-lg bg-primary text-primary-foreground">
            <Handshake className="size-6" aria-hidden="true" />
          </div>
          <div className="text-center">
            <div className="text-xl font-bold">Partner Portal</div>
            <div className="text-sm text-muted-foreground">Gleent Affiliate</div>
          </div>
        </div>
        <Card className="shadow-none">
          <CardHeader>
            <CardTitle className="text-xl"><h1>{title}</h1></CardTitle>
            {description && <CardDescription>{description}</CardDescription>}
          </CardHeader>
          <CardContent>{children}</CardContent>
        </Card>
      </div>
    </main>
  )
}

export function PartnerAuthFeedback({ error, message }: { error?: string; message?: string }) {
  if (error) {
    return <p className="rounded-lg bg-destructive/10 p-3 text-sm text-destructive" role="alert">{error}</p>
  }
  if (message) {
    return <p className="rounded-lg bg-muted p-3 text-sm" role="status">{message}</p>
  }
  return null
}

export function partnerAuthError(error: unknown, fallback: string) {
  if (typeof error !== "object" || error === null) return fallback
  const response = error as { message?: unknown; errors?: Record<string, string[]> }
  const firstValidationError = Object.values(response.errors ?? {})[0]?.[0]
  return firstValidationError ?? (typeof response.message === "string" ? response.message : fallback)
}
